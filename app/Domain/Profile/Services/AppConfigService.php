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
            // Social logins are advertised only when their client IDs are configured (an admin row can still switch them OFF).
            // The static default is false, so a server without IDs never shows a login button that would answer provider_not_configured.
            $stored = is_array($rows['flags'] ?? null) ? $rows['flags'] : [];
            foreach (['apple_login' => 'apple', 'google_login' => 'google'] as $flag => $provider) {
                $configured = ! empty(config("profile.auth.$provider.client_ids"));
                $out['flags'][$flag] = $configured && (bool) ($stored[$flag] ?? true);
            }

            return $out;
        });
    }

    /** Client-facing view for GET /config: server-only switches (ai.*, per-IP abuse limits) are never exposed. */
    public function public(): array
    {
        $all = $this->all();
        unset($all['ai'], $all['quotas']['ai_new_account_per_ip_per_day']);

        return $all;
    }

    /** Dotted lookup: getPath('quotas.chat_per_month'). (get() takes a top-level key only: get('quotas.x') is always null.) */
    public function getPath(string $path, mixed $default = null): mixed
    {
        return \Illuminate\Support\Arr::get($this->all(), $path, $default);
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
