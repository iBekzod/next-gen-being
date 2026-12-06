<?php

namespace App\Services\Content;

use App\Models\Post;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Topic-aware "related posts" and affiliate-cluster helpers.
 *
 * Old behaviour: same category, most viewed -> a Namecheap post got
 * Kubernetes and Next.js articles. Now: posts that share the same affiliate
 * program first (comparison posts leading), then by number of shared tags.
 * Affiliate posts never fall back to "same category only".
 */
class RelatedPosts
{
    /** Titles that signal a buyer-intent / comparison post. */
    private const COMPARISON_TITLE = '/\b(vs\.?|versus|alternatives?|pricing|review|compare|comparison)\b/i';

    /** Program slug this post sends readers to most often (live programs only), or null. */
    public function affiliateSlug(Post $post): ?string
    {
        // Memoized per request (the view and the related-posts query both ask).
        static $memo = [];
        $key = $post->id . '|' . strlen((string) $post->content) . '|' . md5((string) json_encode(array_map(fn ($l) => $l['url'] ?? '', config('affiliate.links', []))));
        if ($post->id && array_key_exists($key, $memo)) {
            return $memo[$key];
        }

        return $post->id ? ($memo[$key] = $this->detectSlug($post)) : $this->detectSlug($post);
    }

    private function detectSlug(Post $post): ?string
    {
        $content = (string) $post->content;
        if ($content === '' || ! str_contains($content, '/go/')) {
            return null;
        }

        $best = null;
        $bestCount = 0;
        foreach (config('affiliate.links', []) as $slug => $link) {
            if (trim((string) ($link['url'] ?? '')) === '') {
                continue; // no referral URL = earns nothing, not an affiliate cluster
            }
            $count = preg_match_all('#/go/' . preg_quote($slug, '#') . '(?![A-Za-z0-9_-])#', $content);
            if ($count > $bestCount) {
                $best = $slug;
                $bestCount = $count;
            }
        }

        return $best;
    }

    public function isComparison(Post $post): bool
    {
        return (bool) preg_match(self::COMPARISON_TITLE, (string) $post->title);
    }

    /** Other published posts that link to the same program. */
    public function cluster(Post $post, string $slug): Collection
    {
        return Post::published()
            ->where('id', '!=', $post->id)
            ->where('content', 'like', '%/go/' . $slug . '%')
            ->get(['id', 'title', 'slug', 'category_id', 'views_count', 'read_time', 'content'])
            ->filter(fn (Post $p) => (bool) preg_match('#/go/' . preg_quote($slug, '#') . '(?![A-Za-z0-9_-])#', (string) $p->content))
            ->values();
    }

    /** Comparison posts in the same affiliate cluster (for internal links near the top). */
    public function comparisons(Post $post, int $limit = 3): Collection
    {
        return Cache::remember("post:{$post->id}:cmp:v1", 3600, function () use ($post, $limit) {
            $slug = $this->affiliateSlug($post);
            if (! $slug) {
                return collect();
            }

            return $this->cluster($post, $slug)
                ->filter(fn (Post $p) => $this->isComparison($p))
                ->sortByDesc('views_count')
                ->take($limit)
                ->map(fn (Post $p) => $p->only(['id', 'title', 'slug']))
                ->values();
        });
    }

    /** Ranked, topic-relevant posts (ids cached 1h, models loaded fresh). */
    public function ranked(Post $post, int $limit = 6): Collection
    {
        $ids = Cache::remember("post:{$post->id}:related:v2:{$limit}", 3600, function () use ($post, $limit) {
            $slug = $this->affiliateSlug($post);
            $tagIds = $post->tags()->pluck('tags.id')->all();

            // Generic tags (devops, web-development) say little: weight a tag by how
            // rare it is, so a Namecheap post matches on dns/domains, not on "devops".
            $tagUse = $tagIds
                ? \Illuminate\Support\Facades\DB::table('post_tags')->whereIn('tag_id', $tagIds)->groupBy('tag_id')->selectRaw('tag_id, count(*) as c')->pluck('c', 'tag_id')->all()
                : [];

            $clusterIds = $slug ? $this->cluster($post, $slug)->pluck('id')->all() : [];

            $candidates = Post::published()
                ->where('id', '!=', $post->id)
                ->where(function ($q) use ($post, $tagIds, $clusterIds, $slug) {
                    $q->whereIn('id', $clusterIds ?: [0]);
                    if ($tagIds) {
                        $q->orWhereHas('tags', fn ($t) => $t->whereIn('tags.id', $tagIds));
                    }
                    if (! $slug) {
                        $q->orWhere('category_id', $post->category_id);
                    }
                })
                ->with('tags:id')
                ->get(['id', 'title', 'category_id', 'views_count']);

            return $candidates->map(function (Post $c) use ($post, $tagIds, $clusterIds, $tagUse) {
                $shared = 0.0;
                foreach (array_intersect($c->tags->pluck('id')->all(), $tagIds) as $tid) {
                    $shared += 1 / max(1, ($tagUse[$tid] ?? 1) / 5);
                }
                $inCluster = in_array($c->id, $clusterIds, true);
                $score = ($inCluster ? 1000 : 0)
                    + ($inCluster && $this->isComparison($c) ? 500 : 0)
                    + $shared * 100
                    + ($c->category_id === $post->category_id ? 10 : 0);

                return ['id' => $c->id, 'score' => $score, 'views' => (int) $c->views_count];
            })
                ->filter(fn ($r) => $r['score'] >= ($slug ? 40 : 10)) // affiliate posts: shared tag or cluster only, never category-only noise
                ->sortBy([['score', 'desc'], ['views', 'desc']])
                ->take($limit)
                ->pluck('id')
                ->all();
        });

        if (! $ids) {
            return collect();
        }

        $byId = Post::published()->whereIn('id', $ids)->with(['author', 'category'])->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $byId->get($id))->filter()->values();
    }
}
