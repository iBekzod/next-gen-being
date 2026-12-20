<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** One-time server-issued nonces: an id_token can be used once, only with a nonce we issued. */
class NonceStore
{
    public function issue(): string
    {
        $nonce = Str::random(40);
        $this->store()->put($this->key($nonce), 1, (int) config('profile.auth.nonce_ttl_seconds'));

        return $nonce;
    }

    /** @return string the raw nonce (consumed) */
    public function consume(?string $nonce): string
    {
        // forget() reports whether the key existed: only one concurrent consumer can win
        if (! $nonce || ! $this->store()->has($this->key($nonce)) || ! $this->store()->forget($this->key($nonce))) {
            throw ProfileApiException::make('invalid_nonce', 'Nonce eskirgan yoki noto\'g\'ri. Qayta urinib ko\'ring.', 401, 'nonce');
        }

        return $nonce;
    }

    private function key(string $nonce): string
    {
        return config('profile.cache_prefix').'nonce:'.hash('sha256', $nonce);
    }

    private function store(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store(config('profile.cache_store'));
    }
}
