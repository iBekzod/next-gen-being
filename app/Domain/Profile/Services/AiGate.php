<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Fail-closed switches in front of every AI call: ai.enabled, daily call limit, new-account per-IP limit. */
class AiGate
{
    public function __construct(private readonly AppConfigService $config)
    {
    }

    public function assertEnabled(): void
    {
        $limit = $this->config->getPath('ai.daily_calls_limit');
        if ($this->config->getPath('ai.enabled') !== true || ! is_numeric($limit) || (int) $limit <= 0) {
            throw ProfileApiException::make('ai_budget', 'AI hozircha o\'chiq.', 503);
        }
    }

    /** Called AFTER the job row is inserted: counts every job of today (any status) including this one. */
    public function assertWithinDailyCalls(): void
    {
        $start = QuotaPeriod::now()->startOfDay()->utc();
        $n = AiJob::where('created_at', '>=', $start)->count();
        if ($n > (int) $this->config->getPath('ai.daily_calls_limit')) {
            throw ProfileApiException::make('ai_budget', 'AI kunlik chegarasi tugadi.', 503);
        }
    }

    /** Accounts younger than 24 h share a per-IP daily ceiling (hash only, cache only, never the database). */
    public function assertNewAccountIp(User $user, Request $request): void
    {
        if (! $user->created_at || $user->created_at->lt(now()->subDay())) {
            return;
        }
        $limit = (int) $this->config->getPath('quotas.ai_new_account_per_ip_per_day');
        $cache = Cache::store(config('profile.cache_store'));
        $key = config('profile.cache_prefix').'ai-ip:'.hash('sha256', (string) $request->ip()).':'.QuotaPeriod::today();
        $cache->add($key, 0, now()->addHours(25));
        if ((int) $cache->increment($key) > $limit) {
            throw ProfileApiException::make('ai_new_account_limit', 'Yangi akkauntlar uchun kunlik AI chegarasi tugadi.', 429);
        }
    }
}
