<?php

namespace App\Domain\Profile\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sign in with Apple REST: exchange authorization_code (to hold a revocable refresh token) and revoke on account deletion. */
class AppleClient
{
    public function configured(): bool
    {
        $c = config('profile.auth.apple');

        return ! empty($c['team_id']) && ! empty($c['key_id']) && ! empty($c['private_key']) && ! empty($c['client_id']);
    }

    /** @return string|null Apple refresh_token, null when not configured or exchange failed */
    public function exchangeCode(string $authorizationCode): ?string
    {
        if (! $this->configured()) {
            return null;
        }
        $c = config('profile.auth.apple');
        try {
            $res = Http::asForm()->timeout(8)->post($c['token_url'], [
                'client_id' => $c['client_id'],
                'client_secret' => $this->clientSecret(),
                'code' => $authorizationCode,
                'grant_type' => 'authorization_code',
            ]);
        } catch (Throwable $e) {
            Log::warning('profile.apple.exchange_failed', ['error' => class_basename($e)]);

            return null;
        }

        return $res->ok() ? ($res->json('refresh_token') ?: null) : null;
    }

    /** @return bool true when Apple accepted the revoke */
    public function revoke(string $refreshToken): bool
    {
        $c = config('profile.auth.apple');
        $res = Http::asForm()->timeout(8)->post($c['revoke_url'], [
            'client_id' => $c['client_id'],
            'client_secret' => $this->clientSecret(),
            'token' => $refreshToken,
            'token_type_hint' => 'refresh_token',
        ]);

        return $res->ok();
    }

    private function clientSecret(): string
    {
        $c = config('profile.auth.apple');
        $key = str_replace('\n', "\n", (string) $c['private_key']);
        $now = time();

        return JWT::encode([
            'iss' => $c['team_id'], 'iat' => $now, 'exp' => $now + 300,
            'aud' => 'https://appleid.apple.com', 'sub' => $c['client_id'],
        ], $key, 'ES256', $c['key_id']);
    }
}
