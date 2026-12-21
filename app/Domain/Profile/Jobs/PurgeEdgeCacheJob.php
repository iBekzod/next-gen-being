<?php

namespace App\Domain\Profile\Jobs;

use App\Domain\Profile\Services\EdgePurge;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Drops the cached public page of a profile (origin `site-keys` set + the edge). ALWAYS dispatched after the DB
 * commit (restore/undo, privacy, template, publish/unpublish, slug change, account delete): a purge before the commit
 * would let the edge re-cache the old page.
 */
class PurgeEdgeCacheJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    /** @param list<string> $slugs every slug whose page must go (old and new on a slug change) */
    public function __construct(public readonly string $profileId, public readonly array $slugs)
    {
        $this->queue = (string) config('profile.cv.queue', 'default');
        $this->afterCommit = true;
    }

    public static function forProfile(string $profileId, string ...$slugs): void
    {
        self::dispatch($profileId, array_values(array_unique($slugs)))->afterCommit();
    }

    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(EdgePurge $edge): void
    {
        $cache = Cache::store(config('profile.cache_store'));
        $setKey = 'site-keys:'.$this->profileId;
        foreach ((array) $cache->get($setKey, []) as $k) {
            $cache->forget((string) $k);
        }
        $cache->forget($setKey);
        $host = (string) config('profile.domain');
        $edge->purge(array_map(fn ($s) => 'https://'.$host.'/'.$s, $this->slugs));
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('profile edge purge failed', ['profile' => $this->profileId, 'slugs' => count($this->slugs), 'exception' => get_class($e)]);
    }
}
