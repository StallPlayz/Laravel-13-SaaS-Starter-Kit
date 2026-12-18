<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleOAuthService
{
    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.gmail.pubsub_topic'))
            && filled(config('services.gmail.pubsub_subscription'))
            && filled(config('services.gmail.push_audience'))
            && filled(config('services.gmail.push_service_account_email'));
    }

    public function authorizationUrl(string $state, string $codeChallenge): string
    {
        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/gmail.readonly',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.$query;
    }

    /**
     * @return array{access_token: string, refresh_token: string|null, expires_in: int}
     */
    public function exchangeCode(string $code, string $codeVerifier): array
    {
        $response = $this->tokenRequest()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'code' => $code,
            'code_verifier' => $codeVerifier,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
        ])->throw()->json();

        if (! is_array($response) || ! is_string($response['access_token'] ?? null)) {
            throw new RuntimeException('Google OAuth did not return an access token.');
        }

        return [
            'access_token' => $response['access_token'],
            'refresh_token' => is_string($response['refresh_token'] ?? null)
                ? $response['refresh_token']
                : null,
            'expires_in' => max(60, (int) ($response['expires_in'] ?? 3600)),
        ];
    }

    private function redirectUri(): string
    {
        return config('services.google.redirect_uri') ?: route('mailbox.google.callback');
    }

    private function tokenRequest(): PendingRequest
    {
        return Http::asForm()
            ->connectTimeout(5)
            ->timeout(15);
    }
}
