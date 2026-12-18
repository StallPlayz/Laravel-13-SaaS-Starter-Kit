<?php

use App\Events\GmailMessageReceived;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\SyncGmailHistory;
use App\Jobs\SyncGmailInitialMailbox;
use App\Models\GmailConnection;
use App\Models\User;
use App\Services\GmailApiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

test('real accounts only see messages from their connected Gmail account', function () {
    $user = User::factory()->create();
    $connection = $user->gmailConnection()->create([
        'gmail_email' => 'connected@gmail.com',
        'access_token' => 'access-token',
        'refresh_token' => 'refresh-token',
    ]);
    $message = $connection->messages()->create([
        'gmail_message_id' => 'gmail-message',
        'from_name' => 'Workspace',
        'from_address' => 'workspace@example.com',
        'subject' => 'Workspace invitation',
        'html_body' => '<p>Join the workspace</p>',
        'received_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('mailbox.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mailbox/Inbox')
            ->where('accountMode', 'real')
            ->where('gmailConnection.email', 'connected@gmail.com')
            ->has('messages', 1)
            ->where('messages.0.id', $message->id)
            ->where('messages.0.subject', 'Workspace invitation'),
        );
});

test('real accounts can only open Gmail messages from their own connection', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $connection = $user->gmailConnection()->create([
        'gmail_email' => 'connected@gmail.com',
        'access_token' => 'access-token',
        'refresh_token' => 'refresh-token',
    ]);
    $message = $connection->messages()->create([
        'gmail_message_id' => 'private-message',
        'from_name' => 'Workspace',
        'from_address' => 'workspace@example.com',
        'subject' => 'Workspace invitation',
        'html_body' => '<p>Private invitation</p>',
        'received_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('mailbox.show', $message->id))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mailbox/Message')
            ->where('message.subject', 'Workspace invitation')
            ->where('message.html_body', '<p>Private invitation</p>'),
        );

    $this->actingAs($otherUser)
        ->get(route('mailbox.show', $message->id))
        ->assertNotFound();
});

test('simulation accounts cannot start Gmail OAuth', function () {
    $simulationUser = User::factory()->create();
    $simulationUser->forceFill(['is_simulation' => true])->save();

    $this->actingAs($simulationUser)
        ->get(route('mailbox.google.connect'))
        ->assertNotFound();
});

test('real accounts can start a Google OAuth flow with state and PKCE', function () {
    config([
        'services.google.client_id' => 'client-id',
        'services.google.client_secret' => 'client-secret',
        'services.gmail.pubsub_topic' => 'projects/demo/topics/gmail',
        'services.gmail.pubsub_subscription' => 'projects/demo/subscriptions/gmail',
        'services.gmail.push_audience' => 'https://app.example.test/api/gmail/pubsub',
        'services.gmail.push_service_account_email' => 'push@example.iam.gserviceaccount.com',
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('mailbox.google.connect'));
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    $response->assertRedirect();
    expect($query['scope'])->toBe('https://www.googleapis.com/auth/gmail.readonly')
        ->and($query['state'])->toBe(session('gmail_oauth.state'))
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['access_type'])->toBe('offline');
});

test('Inertia requests to start Gmail OAuth receive an external location response', function () {
    config([
        'services.google.client_id' => 'client-id',
        'services.google.client_secret' => 'client-secret',
        'services.gmail.pubsub_topic' => 'projects/demo/topics/gmail',
        'services.gmail.pubsub_subscription' => 'projects/demo/subscriptions/gmail',
        'services.gmail.push_audience' => 'https://app.example.test/api/gmail/pubsub',
        'services.gmail.push_service_account_email' => 'push@example.iam.gserviceaccount.com',
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)
                ->version(request()) ?? '',
        ])
        ->get(route('mailbox.google.connect'));

    $response->assertStatus(409)->assertHeader('X-Inertia-Location');
    expect($response->headers->get('X-Inertia-Location'))
        ->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?');
});

test('Google OAuth callback rejects a mismatched state', function () {
    config([
        'services.google.client_id' => 'client-id',
        'services.google.client_secret' => 'client-secret',
        'services.gmail.pubsub_topic' => 'projects/demo/topics/gmail',
        'services.gmail.pubsub_subscription' => 'projects/demo/subscriptions/gmail',
        'services.gmail.push_audience' => 'https://app.example.test/api/gmail/pubsub',
        'services.gmail.push_service_account_email' => 'push@example.iam.gserviceaccount.com',
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('mailbox.google.connect'));
    $oauthState = session('gmail_oauth');

    $this->get(route('mailbox.google.callback', [
        'code' => 'authorization-code',
        'state' => $oauthState['state'].'tampered',
    ]))->assertStatus(419);
});

test('Google OAuth stores encrypted Gmail tokens and queues an initial sync', function () {
    config([
        'services.google.client_id' => 'client-id',
        'services.google.client_secret' => 'client-secret',
        'services.gmail.pubsub_topic' => 'projects/demo/topics/gmail',
        'services.gmail.pubsub_subscription' => 'projects/demo/subscriptions/gmail',
        'services.gmail.push_audience' => 'https://app.example.test/api/gmail/pubsub',
        'services.gmail.push_service_account_email' => 'push@example.iam.gserviceaccount.com',
    ]);
    $user = User::factory()->create();
    Http::preventStrayRequests();
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'plain-access-token',
            'refresh_token' => 'plain-refresh-token',
            'expires_in' => 3600,
        ]),
        'https://gmail.googleapis.com/gmail/v1/users/me/profile' => Http::response([
            'emailAddress' => 'connected@gmail.com',
        ]),
        'https://gmail.googleapis.com/gmail/v1/users/me/watch' => Http::response([
            'historyId' => '9001',
            'expiration' => (string) now()->addDays(6)->getTimestampMs(),
        ]),
    ]);
    Queue::fake([SyncGmailInitialMailbox::class]);

    $this->actingAs($user)->get(route('mailbox.google.connect'));
    $oauthState = session('gmail_oauth');

    $this->get(route('mailbox.google.callback', [
        'code' => 'authorization-code',
        'state' => $oauthState['state'],
    ]))->assertRedirect(route('mailbox.index'));

    $connection = GmailConnection::query()->sole();

    expect($connection->gmail_email)->toBe('connected@gmail.com')
        ->and($connection->refresh_token)->toBe('plain-refresh-token')
        ->and(DB::table('gmail_connections')->where('id', $connection->id)->value('refresh_token'))
        ->not->toBe('plain-refresh-token');

    Queue::assertPushed(
        SyncGmailInitialMailbox::class,
        fn (SyncGmailInitialMailbox $job): bool => $job->connectionId === $connection->id,
    );
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/watch')
        && $request->data()['topicName'] === 'projects/demo/topics/gmail');
});

test('an authenticated Pub/Sub push queues Gmail history sync for the matching connection', function () {
    config([
        'services.gmail.pubsub_subscription' => 'projects/demo/subscriptions/gmail',
        'services.gmail.push_audience' => 'https://app.example.test/api/gmail/pubsub',
        'services.gmail.push_service_account_email' => 'push@example.iam.gserviceaccount.com',
    ]);
    $user = User::factory()->create();
    $user->gmailConnection()->create([
        'gmail_email' => 'connected@gmail.com',
        'access_token' => 'access-token',
        'refresh_token' => 'refresh-token',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
            'aud' => 'https://app.example.test/api/gmail/pubsub',
            'email' => 'push@example.iam.gserviceaccount.com',
            'email_verified' => 'true',
            'iss' => 'https://accounts.google.com',
            'exp' => now()->addMinutes(10)->timestamp,
        ]),
    ]);
    Queue::fake([SyncGmailHistory::class]);
    $data = base64_encode(json_encode([
        'emailAddress' => 'connected@gmail.com',
        'historyId' => '9002',
    ], JSON_THROW_ON_ERROR));

    $this->withToken('signed-pubsub-jwt')
        ->postJson(route('gmail.pubsub'), [
            'subscription' => 'projects/demo/subscriptions/gmail',
            'message' => [
                'messageId' => 'pubsub-id',
                'data' => $data,
            ],
        ])
        ->assertNoContent();

    Queue::assertPushed(
        SyncGmailHistory::class,
        fn (SyncGmailHistory $job): bool => $job->emailAddress === 'connected@gmail.com'
            && $job->historyId === '9002',
    );
});

test('Gmail message sync stores matching collaboration messages and broadcasts new arrivals', function () {
    $user = User::factory()->create();
    $connection = $user->gmailConnection()->create([
        'gmail_email' => 'connected@gmail.com',
        'access_token' => 'access-token',
        'refresh_token' => 'refresh-token',
        'access_token_expires_at' => now()->addHour(),
    ]);
    Event::fake([GmailMessageReceived::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/gmail-message*' => Http::response([
            'id' => 'gmail-message-1',
            'threadId' => 'thread-1',
            'internalDate' => (string) now()->getTimestampMs(),
            'snippet' => 'Please join the workspace',
            'payload' => [
                'mimeType' => 'text/html',
                'headers' => [
                    ['name' => 'From', 'value' => 'Workspace Team <team@example.com>'],
                    ['name' => 'Subject', 'value' => 'Workspace invitation'],
                ],
                'body' => [
                    'data' => rtrim(strtr(base64_encode('<p>Join the workspace</p>'), '+/', '-_'), '='),
                ],
            ],
        ]),
    ]);

    expect(app(GmailApiService::class)->syncMessage($connection, 'gmail-message-1'))->toBeTrue();

    $message = $connection->messages()->sole();
    expect($message->subject)->toBe('Workspace invitation')
        ->and($message->from_address)->toBe('team@example.com')
        ->and($message->html_body)->toBe('<p>Join the workspace</p>');

    Event::assertDispatched(
        GmailMessageReceived::class,
        fn (GmailMessageReceived $event): bool => $event->userId === $user->id
            && $event->messageId === $message->id,
    );
});

test('Gmail message sync skips mail unrelated to collaboration', function () {
    $user = User::factory()->create();
    $connection = $user->gmailConnection()->create([
        'gmail_email' => 'connected@gmail.com',
        'access_token' => 'access-token',
        'refresh_token' => 'refresh-token',
        'access_token_expires_at' => now()->addHour(),
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/unrelated-message*' => Http::response([
            'id' => 'unrelated-message',
            'threadId' => 'thread-3',
            'internalDate' => (string) now()->getTimestampMs(),
            'payload' => [
                'mimeType' => 'text/plain',
                'headers' => [
                    ['name' => 'From', 'value' => 'Friend <friend@example.com>'],
                    ['name' => 'Subject', 'value' => 'Dinner plans'],
                ],
                'body' => [
                    'data' => rtrim(strtr(base64_encode('Are you free tonight?'), '+/', '-_'), '='),
                ],
            ],
        ]),
    ]);

    expect(app(GmailApiService::class)->syncMessage($connection, 'unrelated-message'))->toBeFalse()
        ->and($connection->messages()->exists())->toBeFalse();
});

test('Gmail history updates stored messages and advances the account history cursor', function () {
    $user = User::factory()->create();
    $connection = $user->gmailConnection()->create([
        'gmail_email' => 'connected@gmail.com',
        'access_token' => 'access-token',
        'refresh_token' => 'refresh-token',
        'access_token_expires_at' => now()->addHour(),
        'history_id' => '9001',
    ]);
    Event::fake([GmailMessageReceived::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/history*' => Http::response([
            'historyId' => '9003',
            'history' => [
                [
                    'id' => '9002',
                    'messagesAdded' => [
                        ['message' => ['id' => 'gmail-message-2']],
                    ],
                ],
            ],
        ]),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/gmail-message-2*' => Http::response([
            'id' => 'gmail-message-2',
            'threadId' => 'thread-2',
            'internalDate' => (string) now()->getTimestampMs(),
            'payload' => [
                'mimeType' => 'text/plain',
                'headers' => [
                    ['name' => 'From', 'value' => 'Workspace Team <team@example.com>'],
                    ['name' => 'Subject', 'value' => 'Collaboration invitation'],
                ],
                'body' => [
                    'data' => rtrim(strtr(base64_encode('Join our workspace'), '+/', '-_'), '='),
                ],
            ],
        ]),
    ]);

    SyncGmailHistory::dispatchSync('connected@gmail.com', '9002');

    expect($connection->fresh()->history_id)->toBe('9003')
        ->and($connection->messages()->where('gmail_message_id', 'gmail-message-2')->exists())
        ->toBeTrue();
});

test('Pub/Sub rejects requests without a verified Google push token', function () {
    Http::preventStrayRequests();

    $this->postJson(route('gmail.pubsub'), [
        'subscription' => 'projects/demo/subscriptions/gmail',
        'message' => ['data' => 'e30='],
    ])->assertUnauthorized();
});
