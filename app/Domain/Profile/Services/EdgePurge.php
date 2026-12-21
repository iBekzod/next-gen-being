<?php

namespace App\Domain\Profile\Services;

use Illuminate\Support\Facades\Http;

/**
 * Cloudflare cache purge by URL (POST /zones/{zone}/purge_cache {"files":[...]}, Bearer API token).
 * Without a token and zone the purge is a no-op (stage, local, tests): the origin cache and ETag still protect correctness.
 */
class EdgePurge
{
    public function enabled(): bool
    {
        return (string) config('profile.edge.token') !== '' && (string) config('profile.edge.zone_id') !== '';
    }

    /** @param list<string> $urls at most 30 per Cloudflare call @throws \RuntimeException when the API refuses */
    public function purge(array $urls): void
    {
        if (! $this->enabled() || $urls === []) {
            return;
        }
        foreach (array_chunk(array_values(array_unique($urls)), 30) as $chunk) {
            $r = Http::withToken((string) config('profile.edge.token'))->timeout(10)
                ->post('https://api.cloudflare.com/client/v4/zones/'.config('profile.edge.zone_id').'/purge_cache', ['files' => $chunk]);
            if (! $r->successful() || $r->json('success') !== true) {
                throw new \RuntimeException('edge purge failed: HTTP '.$r->status()); // never the body or the token
            }
        }
    }
}
