<?php

namespace Tests\Support;

use App\Domain\Profile\Services\NonceStore;
use App\Domain\Profile\Services\TokenService;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

trait ProfileApiHelpers
{
    protected string $host = 'profile.nextgenbeing.com';
    protected array $rsa = [];

    protected function setUpProfile(): void
    {
        config([
            'profile.auth.google.client_ids' => ['google-client-1'],
            'profile.auth.apple.client_ids' => ['uz.test.app'],
            'profile.owner_email' => 'owner@example.test',
            'profile.auth.google.require_nonce' => false, // default is true; see OidcAuthTest::test_google_requires_a_nonce_by_default
        ]);
        Cache::flush();
        // Livewire keeps a static "no-store" flag that leaks from earlier Livewire tests into later requests.
        \Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache::$disableBackButtonCache = false;
        $this->rsa = $this->makeKey();
        $this->fakeJwks();
    }

    /** @return array{private:\OpenSSLAsymmetricKey,n:string,e:string,kid:string} */
    protected function makeKey(string $kid = 'k1'): array
    {
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $d = openssl_pkey_get_details($res);
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

        return ['private' => $res, 'n' => $b64($d['rsa']['n']), 'e' => $b64($d['rsa']['e']), 'kid' => $kid];
    }

    protected function fakeJwks(?array $key = null): void
    {
        $this->resetHttpFake(); // later fakes must override earlier ones
        $k = $key ?? $this->rsa;
        $jwks = ['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $k['kid'], 'n' => $k['n'], 'e' => $k['e']]]];
        Http::fake([
            'www.googleapis.com/oauth2/v3/certs' => Http::response($jwks),
            'appleid.apple.com/auth/keys' => Http::response($jwks),
        ]);
    }

    protected function resetHttpFake(): void
    {
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
    }

    protected function idToken(array $claims, ?array $key = null): string
    {
        $k = $key ?? $this->rsa;

        return JWT::encode($claims, $k['private'], 'RS256', $k['kid']);
    }

    protected function googleClaims(array $over = []): array
    {
        return array_merge([
            'iss' => 'https://accounts.google.com', 'aud' => 'google-client-1', 'sub' => 'g-sub-1',
            'email' => 'ali@example.test', 'email_verified' => true, 'name' => 'Ali Valiyev',
            'iat' => time() - 10, 'exp' => time() + 600,
        ], $over);
    }

    protected function appleClaims(string $rawNonce, array $over = []): array
    {
        return array_merge([
            'iss' => 'https://appleid.apple.com', 'aud' => 'uz.test.app', 'sub' => 'a-sub-1',
            'email' => 'relay@privaterelay.appleid.test', 'email_verified' => 'true', 'nonce' => hash('sha256', $rawNonce),
            'iat' => time() - 10, 'exp' => time() + 600,
        ], $over);
    }

    protected function nonce(): string
    {
        return app(NonceStore::class)->issue();
    }

    protected function api(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        // The app instance is reused between requests of one test: drop guard-cached users like a fresh HTTP request would.
        $this->app['auth']->forgetGuards();

        return $this->json($method, 'https://'.$this->host.'/api/v1'.$uri, $data, $headers);
    }

    /** Creates a profile-app session for a user and returns [bearerHeader, tokens]. */
    protected function profileSession(User $user): array
    {
        $t = app(TokenService::class)->issueNewSession($user, ['device_name' => 'Test phone', 'platform' => 'ios']);

        return [['Authorization' => 'Bearer '.$t['access_token']], $t];
    }

    protected function bearer(User $user): array
    {
        return $this->profileSession($user)[0];
    }

    protected function googleLogin(array $claimOver = []): TestResponse
    {
        return $this->api('POST', '/auth/google', ['id_token' => $this->idToken($this->googleClaims($claimOver))]);
    }
}
