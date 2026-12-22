<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\VerifiedIdentity;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifies a Google / Apple OpenID Connect id_token against the provider's JWKS.
 * RS256 only (the algorithm is pinned by the key set, never read from the token header).
 */
class OidcVerifier
{
    public function __construct(private readonly NonceStore $nonces)
    {
    }

    public function google(string $idToken, ?string $nonce): VerifiedIdentity
    {
        $cfg = config('profile.auth.google');
        $this->assertConfigured($cfg['client_ids']);
        $claims = $this->decode($idToken, $cfg['jwks_url']);

        $this->assertClaims($claims, $cfg['issuers'], $cfg['client_ids'], 'google');
        // Google supports an optional nonce: when the app sends one it must be ours and match.
        $claimNonce = $claims->nonce ?? null;
        if ($cfg['require_nonce'] || $nonce !== null || $claimNonce !== null) {
            $this->assertNonce($claimNonce, $nonce);
        }

        return new VerifiedIdentity(
            provider: 'google',
            subject: (string) $claims->sub,
            email: isset($claims->email) ? mb_strtolower((string) $claims->email) : null,
            emailVerified: $this->truthy($claims->email_verified ?? false),
            name: isset($claims->name) ? (string) $claims->name : null,
        );
    }

    public function apple(string $idToken, ?string $nonce, ?string $authorizationCode = null): VerifiedIdentity
    {
        $cfg = config('profile.auth.apple');
        $this->assertConfigured($cfg['client_ids']);
        $claims = $this->decode($idToken, $cfg['jwks_url']);

        $this->assertClaims($claims, [$cfg['issuer']], $cfg['client_ids'], 'apple');
        // Apple nonce is mandatory for us (replay protection).
        $this->assertNonce($claims->nonce ?? null, $nonce);

        return new VerifiedIdentity(
            provider: 'apple',
            subject: (string) $claims->sub,
            email: isset($claims->email) ? mb_strtolower((string) $claims->email) : null,
            emailVerified: $this->truthy($claims->email_verified ?? false),
            name: null, // Apple sends the name only once, client-side; the app passes it separately.
            appleAuthorizationCode: $authorizationCode,
        );
    }

    /** Fail closed BEFORE any JWKS download: an unconfigured provider answers 503 provider_not_configured, never 500. */
    private function assertConfigured(array $audiences): void
    {
        if (empty($audiences)) {
            throw ProfileApiException::make('provider_not_configured', 'Bu kirish usuli hozircha sozlanmagan.', 503);
        }
    }

    private function assertNonce(?string $claimNonce, ?string $rawNonce): void
    {
        $raw = $this->nonces->consume($rawNonce);
        // Apple/Google flows may embed the raw nonce or its sha256 hex (iOS plugins hash it first).
        if (! $claimNonce || ! (hash_equals($raw, $claimNonce) || hash_equals(hash('sha256', $raw), $claimNonce))) {
            throw ProfileApiException::make('invalid_nonce', 'Nonce mos kelmadi.', 401, 'nonce');
        }
    }

    private function assertClaims(object $claims, array $issuers, array $audiences, string $provider): void
    {
        $this->assertConfigured($audiences);
        $aud = (array) ($claims->aud ?? []);
        if (! in_array($claims->iss ?? null, $issuers, true) || ! array_intersect($aud, $audiences) || empty($claims->sub)) {
            throw $this->invalid();
        }
    }

    private function decode(string $idToken, string $jwksUrl): object
    {
        JWT::$leeway = 60;
        $keys = $this->jwks($jwksUrl, false);
        try {
            return JWT::decode($idToken, JWK::parseKeySet($keys, 'RS256'));
        } catch (\UnexpectedValueException $e) {
            // Unknown kid: keys may have rotated. Refresh once, then give up.
            if (str_contains($e->getMessage(), '"kid"')) {
                try {
                    return JWT::decode($idToken, JWK::parseKeySet($this->jwks($jwksUrl, true), 'RS256'));
                } catch (Throwable) {
                    throw $this->invalid();
                }
            }
            throw $this->invalid();
        } catch (Throwable) {
            throw $this->invalid();
        }
    }

    /** @return array<string,mixed> */
    private function jwks(string $url, bool $force): array
    {
        $store = Cache::store(config('profile.cache_store'));
        $key = config('profile.cache_prefix').'jwks:'.hash('sha256', $url);
        if (! $force && ($cached = $store->get($key))) {
            return $cached;
        }
        try {
            $res = Http::timeout(5)->retry(2, 200, throw: false)->acceptJson()->get($url);
        } catch (Throwable) {
            throw ProfileApiException::make('provider_unavailable', 'Kirish xizmati vaqtincha javob bermayapti.', 503);
        }
        $json = $res->json();
        if (! $res->ok() || ! isset($json['keys'])) {
            throw ProfileApiException::make('provider_unavailable', 'Kirish xizmati vaqtincha javob bermayapti.', 503);
        }
        $store->put($key, $json, (int) config('profile.auth.jwks_cache_seconds'));

        return $json;
    }

    private function truthy(mixed $v): bool
    {
        return $v === true || $v === 'true' || $v === 1 || $v === '1';
    }

    private function invalid(): ProfileApiException
    {
        return ProfileApiException::make('invalid_token', 'Kirish tokeni yaroqsiz.', 401, 'id_token');
    }
}
