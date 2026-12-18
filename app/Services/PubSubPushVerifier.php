<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PubSubPushVerifier
{
    public function isValid(?string $token): bool
    {
        $expectedAudience = config('services.gmail.push_audience');
        $expectedEmail = config('services.gmail.push_service_account_email');

        if (! is_string($token) || $token === ''
            || ! is_string($expectedAudience) || $expectedAudience === ''
            || ! is_string($expectedEmail) || $expectedEmail === '') {
            return false;
        }

        $claims = Cache::remember(
            'gmail-pubsub-jwt:'.hash('sha256', $token),
            now()->addMinutes(5),
            function () use ($token): ?array {
                $response = Http::connectTimeout(3)
                    ->timeout(8)
                    ->get('https://oauth2.googleapis.com/tokeninfo', [
                        'id_token' => $token,
                    ]);

                if ($response->serverError()) {
                    $response->throw();
                }

                $claims = $response->successful() ? $response->json() : null;

                return is_array($claims) ? $claims : null;
            },
        );

        if (! is_array($claims)) {
            return false;
        }

        $audiences = is_array($claims['aud'] ?? null)
            ? $claims['aud']
            : [$claims['aud'] ?? null];

        return in_array($expectedAudience, $audiences, true)
            && ($claims['email'] ?? null) === $expectedEmail
            && in_array($claims['email_verified'] ?? null, [true, 'true', 1, '1'], true)
            && in_array($claims['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            && is_numeric($claims['exp'] ?? null)
            && (int) $claims['exp'] > now()->timestamp;
    }
}
