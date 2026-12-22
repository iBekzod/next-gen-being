<?php

namespace App\Domain\Profile\Ai;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Driver chain `http,cli`: the Mac first; when it is unreachable (provider_unavailable) fall back to the on-server `cli` provider.
 * The fallback is guarded because the server is a 2 GB box shared with the site:
 *  - its own semaphore (`fallback_parallel`, default 1) separate from the global AiConcurrency slots;
 *  - it is skipped (fast 503 ai_busy) when MemAvailable < `min_mem_available_mb` (300) or swap use is above `max_swap_used_pct`;
 *  - the claude child is memory-capped by the cgroup of the php-fpm unit (MemoryMax, see RUNBOOK).
 * Only provider_unavailable falls through: ai_busy (Mac at its cap), timeouts and bad output are returned as they are
 * (a fallback after a spent deadline cannot finish anyway). CV analysis falls back only with `fallback_cv=true`.
 */
class ChainProvider implements ProfileAiProvider
{
    /** @param null|callable():?array{mem_available_mb:int,swap_total_mb:int,swap_free_mb:int} $memory test seam */
    public function __construct(private readonly ProfileAiProvider $primary, private readonly ProfileAiProvider $fallback, private readonly array $cfg = [], private $memory = null)
    {
    }

    public function chat(ChatInput $input): ChatOutput
    {
        try {
            return $this->primary->chat($input);
        } catch (AiProviderException $e) {
            $this->guard($e, $input->deadline, false);

            return $this->guarded($input->deadline, fn () => $this->fallback->chat($input));
        }
    }

    public function analyzeCv(CvInput $input): ChatOutput
    {
        try {
            return $this->primary->analyzeCv($input);
        } catch (AiProviderException $e) {
            $this->guard($e, $input->deadline, true);

            return $this->guarded($input->deadline, fn () => $this->fallback->analyzeCv($input));
        }
    }

    private function guard(AiProviderException $e, \Carbon\CarbonInterface $deadline, bool $cv): void
    {
        if ($e->errorCode !== 'provider_unavailable' || ($cv && empty($this->cfg['fallback_cv']))) {
            throw $e;
        }
        if (! $this->memoryOk()) {
            Log::warning('profile.ai: fallback skipped, low memory');
            throw AiProviderException::busy();
        }
    }

    private function guarded(\Carbon\CarbonInterface $deadline, callable $run): ChatOutput
    {
        $store = Cache::store(config('profile.cache_store'));
        if (! $store->getStore() instanceof LockProvider) {
            throw AiProviderException::unavailable();
        }
        $hold = max(10, (int) now()->diffInSeconds($deadline, false) + 5);
        $slots = max(1, (int) ($this->cfg['fallback_parallel'] ?? 1));
        $lock = null;
        for ($i = 0; $i < $slots && ! $lock; $i++) {
            $l = $store->lock(config('profile.cache_prefix').'ai-cli-slot:'.$i, $hold);
            $lock = $l->get() ? $l : null;
        }
        if (! $lock) {
            throw AiProviderException::busy();
        }
        try {
            return $run();
        } finally {
            $lock->release();
        }
    }

    private function memoryOk(): bool
    {
        $m = $this->memory ? ($this->memory)() : self::readMeminfo();
        if ($m === null) {
            return true; // not Linux (dev): nothing to measure
        }
        if ($m['mem_available_mb'] < (int) ($this->cfg['min_mem_available_mb'] ?? 300)) {
            return false;
        }
        $maxSwap = (int) ($this->cfg['max_swap_used_pct'] ?? 100);
        if ($maxSwap < 100 && $m['swap_total_mb'] > 0 && (100 * ($m['swap_total_mb'] - $m['swap_free_mb']) / $m['swap_total_mb']) > $maxSwap) {
            return false;
        }

        return true;
    }

    public static function readMeminfo(string $file = '/proc/meminfo'): ?array
    {
        $t = is_readable($file) ? (string) @file_get_contents($file) : '';
        $kb = [];
        foreach (['MemAvailable', 'SwapTotal', 'SwapFree'] as $k) {
            if (! preg_match('/^'.$k.':\s+(\d+) kB/m', $t, $mm)) {
                return null;
            }
            $kb[$k] = (int) $mm[1];
        }

        return ['mem_available_mb' => intdiv($kb['MemAvailable'], 1024), 'swap_total_mb' => intdiv($kb['SwapTotal'], 1024), 'swap_free_mb' => intdiv($kb['SwapFree'], 1024)];
    }
}
