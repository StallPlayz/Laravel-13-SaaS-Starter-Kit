<?php

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

test('workspace invitations to simulation accounts are captured without sending email', function () {
    Mail::fake();

    $owner = User::factory()->create();
    $simulationAccount = User::factory()->create([
        'email' => 'syncdesk.invitee@gmail.com',
    ]);
    $simulationAccount->forceFill(['is_simulation' => true])->save();
    $workspace = Workspace::factory()->create([
        'owner_id' => $owner->id,
        'name' => "<script>alert('xss')</script>",
    ]);

    $this->actingAs($owner)
        ->post(route('workspaces.invitations.store', $workspace), [
            'email' => $simulationAccount->email,
            'role' => 'member',
        ])
        ->assertRedirect();

    $invitation = WorkspaceInvitation::query()
        ->where('email', $simulationAccount->email)
        ->firstOrFail();
    $message = $simulationAccount->simulationMailboxMessages()->sole();

    expect($message->subject)->toBe("You've been invited to join <script>alert('xss')</script> on SyncDesk")
        ->and($message->action_url)->toBe(route('invitations.accept', ['token' => $invitation->token]))
        ->and($message->html_body)
        ->toContain('Workspace Invitation')
        ->toContain('&lt;script&gt;')
        ->not->toContain("<script>alert('xss')</script>");

    Mail::assertNothingOutgoing();
});

test('simulation account owners can read captured mail and messages become read', function () {
    $simulationAccount = User::factory()->create();
    $simulationAccount->forceFill(['is_simulation' => true])->save();
    $message = $simulationAccount->simulationMailboxMessages()->create([
        'from_name' => 'SyncDesk',
        'from_address' => 'hello@example.com',
        'subject' => 'Workspace invitation',
        'html_body' => '<p>Invite content</p>',
        'action_url' => 'http://localhost/invitations/test-token',
    ]);

    $response = $this->actingAs($simulationAccount)->get(route('mailbox.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('Mailbox/Inbox')
        ->where('accountMode', 'simulation')
        ->has('messages', 1)
        ->where('messages.0.id', $message->id),
    );

    $this->get(route('mailbox.show', ['messageId' => $message->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mailbox/Message')
            ->where('message.id', $message->id)
            ->where('message.html_body', '<p>Invite content</p>'),
        );

    expect($message->fresh()->read_at)->not->toBeNull();
});

test('real accounts do not use the simulation inbox', function () {
    $simulationAccount = User::factory()->create();
    $simulationAccount->forceFill(['is_simulation' => true])->save();
    $simulationAccount->simulationMailboxMessages()->create([
        'subject' => 'Simulation-only invitation',
        'html_body' => '<p>Not for a real account</p>',
    ]);
    $realAccount = User::factory()->create();

    $this->actingAs($realAccount)
        ->get(route('mailbox.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Mailbox/Inbox')
            ->where('accountMode', 'real')
            ->has('messages', 0),
        );
});

test('users cannot read captured mail belonging to another account', function () {
    $simulationAccount = User::factory()->create();
    $simulationAccount->forceFill(['is_simulation' => true])->save();
    $message = $simulationAccount->simulationMailboxMessages()->create([
        'subject' => 'Private invitation',
        'html_body' => '<p>Private content</p>',
    ]);
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->get(route('mailbox.show', ['messageId' => $message->id]))
        ->assertNotFound();
});

test('mailbox requires authentication', function () {
    $this->get(route('mailbox.index'))
        ->assertRedirect(route('login'));
});

test('notification channel authorizes only its owner', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $authorizeNotifications = Broadcast::connection('null')
        ->getChannels()
        ->get('users.{userId}.notifications');
    $authorizeMailbox = Broadcast::connection('null')
        ->getChannels()
        ->get('users.{userId}.mailbox');

    expect($authorizeNotifications)->toBeCallable()
        ->and($authorizeNotifications($user, $user->id))->toBeTrue()
        ->and($authorizeNotifications($user, $otherUser->id))->toBeFalse()
        ->and($authorizeMailbox)->toBeCallable()
        ->and($authorizeMailbox($user, $user->id))->toBeTrue()
        ->and($authorizeMailbox($user, $otherUser->id))->toBeFalse();
});
