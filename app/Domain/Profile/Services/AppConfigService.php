<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\AppConfigEntry;
use Illuminate\Support\Facades\Cache;

/** app_config rows override config('profile.defaults'); cached 60 s (flush on write). */
class AppConfigService
{
    public function all(): array
    {
        return Cache::store(config('profile.cache_store'))->remember($this->cacheKey(), 60, function () {
            $rows = AppConfigEntry::all()->pluck('value', 'key')->all();
            $out = [];
            foreach (config('profile.defaults') as $k => $default) {
                $v = $rows[$k] ?? $default;
                $out[$k] = (is_array($default) && is_array($v)) ? array_replace_recursive($default, $v) : $v;
            }
            // Phone OTP is only really on when the server flag AND an SMS provider say so.
            $out['flags']['phone_otp'] = (bool) config('profile.auth.phone_otp.enabled');

            return $out;
        });
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        AppConfigEntry::updateOrCreate(['key' => $key], ['value' => $value, 'updated_at' => now()]);
        $this->flush();
    }

    public function flush(): void
    {
        Cache::store(config('profile.cache_store'))->forget($this->cacheKey());
    }

    private function cacheKey(): string
    {
        return config('profile.cache_prefix').'app_config';
    }
}
