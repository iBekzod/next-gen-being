<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Global ceiling of parallel AI (`claude -p`) calls: N slot locks in the cache store (redis in production).
 * acquire() never waits: when all slots are taken it answers 503 ai_busy at once, so a burst of chats cannot
 * pile up in php-fpm workers on a small server. A slot lock has a TTL, so a crashed request frees it by itself.
 */
class AiConcurrency
{
    /** @return Lock the caller MUST release() in a finally block */
    public function acquire(int $holdSeconds): Lock
    {
        $store = Cache::store(config('profile.cache_store'));
        if (! $store->getStore() instanceof LockProvider) {
            // fail closed: without atomic locks the ceiling cannot be enforced
            Log::warning('profile.ai: cache store has no atomic locks; set CACHE_STORE=redis');
            throw ProfileApiException::make('provider_unavailable', 'AI xizmati hozir mavjud emas.', 503);
        }
        $slots = max(1, (int) config('profile.ai.max_parallel'));
        $prefix = config('profile.cache_prefix').'ai-slot:';
        for ($i = 0; $i < $slots; $i++) {
            $lock = $store->lock($prefix.$i, max(5, $holdSeconds));
            if ($lock->get()) {
                return $lock;
            }
        }
        throw ProfileApiException::make('ai_busy', 'AI hozir band. Bir ozdan keyin urinib ko\'ring.', 503, null, ['retry_after' => 5]);
    }
}
