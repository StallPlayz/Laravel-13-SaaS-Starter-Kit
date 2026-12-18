<?php

namespace App\Http\Controllers;

use App\Jobs\SyncGmailHistory;
use App\Jobs\SyncGmailInitialMailbox;
use App\Models\GmailConnection;
use App\Models\User;
use App\Services\GmailApiService;
use App\Services\GoogleOAuthService;
use App\Services\PubSubPushVerifier;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class MailboxGmailController extends Controller
{
    public function connect(Request $request, GoogleOAuthService $googleOAuth): Response|RedirectResponse
    {
        abort_if($request->user()->is_simulation, 404);

        if (! $googleOAuth->isConfigured()) {
            return to_route('mailbox.index')
                ->with('error', 'Gmail OAuth and Pub/Sub are not configured yet.');
        }

        $state = Str::random(64);
        $codeVerifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
        $codeChallenge = rtrim(strtr(
            base64_encode(hash('sha256', $codeVerifier, true)),
            '+/',
            '-_',
        ), '=');

        $request->session()->put('gmail_oauth', [
            'state' => $state,
            'code_verifier' => $codeVerifier,
        ]);

        return Inertia::location($googleOAuth->authorizationUrl($state, $codeChallenge));
    }

    public function callback(
        Request $request,
        GoogleOAuthService $googleOAuth,
        GmailApiService $gmail,
    ): RedirectResponse {
        abort_if($request->user()->is_simulation, 404);

        $oauthSession = $request->session()->pull('gmail_oauth');
        $state = $request->query('state');

        abort_unless(
            is_array($oauthSession)
                && is_string($oauthSession['state'] ?? null)
                && is_string($state)
                && hash_equals($oauthSession['state'], $state),
            419,
        );

        if ($request->filled('error')) {
            return to_route('mailbox.index')->with('error', 'Gmail access was not approved.');
        }

        $code = $request->query('code');
        abort_unless(is_string($code) && is_string($oauthSession['code_verifier'] ?? null), 422);

        /** @var User $user */
        $user = $request->user();

        try {
            $tokens = $googleOAuth->exchangeCode($code, $oauthSession['code_verifier']);
            $profile = $gmail->profileWithAccessToken($tokens['access_token']);
            $email = mb_strtolower($profile['emailAddress']);

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return to_route('mailbox.index')
                    ->with('error', 'Google returned an invalid Gmail account address.');
            }

            $existingConnection = $user->gmailConnection;
            $refreshToken = $tokens['refresh_token']
                ?? ($existingConnection?->gmail_email === $email ? $existingConnection->refresh_token : null);

            if (! is_string($refreshToken) || $refreshToken === '') {
                return to_route('mailbox.index')
                    ->with('error', 'Google did not issue offline access. Please reconnect and approve Gmail access.');
            }

            $alreadyConnected = GmailConnection::query()
                ->where('gmail_email', $email)
                ->where('user_id', '!=', $user->id)
                ->exists();

            if ($alreadyConnected) {
                return to_route('mailbox.index')
                    ->with('error', 'This Gmail account is already connected to another account.');
            }

            $watch = $gmail->watchWithAccessToken($tokens['access_token']);

            $connection = $user->gmailConnection()->updateOrCreate([], [
                'gmail_email' => $email,
                'access_token' => $tokens['access_token'],
                'refresh_token' => $refreshToken,
                'access_token_expires_at' => now()->addSeconds($tokens['expires_in']),
                'history_id' => $watch['historyId'],
                'watch_expires_at' => Carbon::createFromTimestampMs((int) $watch['expiration']),
                'sync_status' => 'syncing',
                'sync_error' => null,
            ]);

            if ($existingConnection !== null && $existingConnection->gmail_email !== $email) {
                $connection->messages()->delete();
            }

            SyncGmailInitialMailbox::dispatch($connection->id);

            return to_route('mailbox.index')->with('success', 'Gmail connected. Initial synchronization has started.');
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Gmail account connection failed', [
                'user_id' => $user->id,
                'status' => $exception instanceof RequestException
                    ? $exception->response?->status()
                    : null,
            ]);

            return to_route('mailbox.index')
                ->with('error', 'Google could not connect Gmail. Check the Google configuration and try again.');
        }
    }

    public function disconnect(
        Request $request,
        GmailApiService $gmail,
    ): RedirectResponse {
        abort_if($request->user()->is_simulation, 404);

        $connection = $request->user()->gmailConnection;

        if ($connection === null) {
            return to_route('mailbox.index');
        }

        try {
            $gmail->stopWatch($connection);
        } catch (ConnectionException|RequestException $exception) {
            Log::notice('Gmail watch could not be stopped during disconnect', [
                'user_id' => $request->user()->id,
                'status' => $exception instanceof RequestException
                    ? $exception->response?->status()
                    : null,
            ]);

            $connection->delete();

            return to_route('mailbox.index')
                ->with('error', 'Gmail was disconnected locally. Google may send push events until its watch expires.');
        }

        $connection->delete();

        return to_route('mailbox.index')->with('success', 'Gmail disconnected.');
    }

    public function push(Request $request, PubSubPushVerifier $verifier): Response
    {
        abort_unless($verifier->isValid($request->bearerToken()), 401);

        $validated = $request->validate([
            'subscription' => ['required', 'string', 'max:512'],
            'message.data' => ['required', 'string', 'max:65536'],
        ]);
        $expectedSubscription = config('services.gmail.pubsub_subscription');

        abort_unless(
            is_string($expectedSubscription)
                && hash_equals($expectedSubscription, $validated['subscription']),
            401,
        );

        $decoded = base64_decode(strtr($validated['message']['data'], '-_', '+/'), true);

        if (! is_string($decoded)) {
            abort(400, 'Invalid Pub/Sub message data.');
        }

        $gmailNotice = json_decode($decoded, true);

        if (! is_array($gmailNotice)
            || ! is_string($gmailNotice['emailAddress'] ?? null)
            || ! is_string($gmailNotice['historyId'] ?? null)
            || ! ctype_digit($gmailNotice['historyId'])) {
            abort(400, 'Invalid Gmail notification payload.');
        }

        $email = mb_strtolower($gmailNotice['emailAddress']);
        $connectionExists = GmailConnection::query()->where('gmail_email', $email)->exists();

        if ($connectionExists) {
            SyncGmailHistory::dispatch($email, $gmailNotice['historyId']);
        }

        return response()->noContent();
    }
}
