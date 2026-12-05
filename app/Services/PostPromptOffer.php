<?php

namespace App\Services;

use App\Models\MarketplaceListing;
use App\Models\Post;
use Illuminate\Support\Facades\Storage;

/**
 * Maqola ichidagi "bepul prompt" bloki uchun listing tanlaydi.
 *
 * Faqat frontend / dizayn / AI-coding teglaridagi postlarga, va faqat
 * prompt fayli haqiqatan diskda bor listingga (aks holda o'quvchi email
 * beradi-yu, yuklab olishda 404 ko'radi).
 */
class PostPromptOffer
{
    public const TAG_SLUGS = [
        'frontend', 'front-end', 'frontend-development',
        'design', 'web-design', 'ui-design', 'ui-ux',
        'css', 'tailwind', 'tailwindcss', 'tailwind-css',
        'frontend-frameworks', 'user-experience',
        'react', 'nextjs', 'vue', 'angular', 'three-js', 'threejs', 'webgl',
        'ai-coding', 'ai-assisted-development', 'ai-tools', 'claude-code', 'cursor', 'vibe-coding',
    ];

    /** @return array{listing: MarketplaceListing, url: string}|null */
    public function for(Post $post): ?array
    {
        if (! $post->tags->pluck('slug')->intersect(self::TAG_SLUGS)->isNotEmpty()) {
            return null;
        }

        $eligible = MarketplaceListing::published()
            ->whereNotNull('thumbnail')
            ->whereHas('tiers', fn ($q) => $q->where('tier', 'prompt')
                ->where('status', 'published')
                ->whereNotNull('file_path'))
            ->with('tiers')
            ->orderBy('id')
            ->get()
            ->filter(function (MarketplaceListing $listing) {
                // PromptGateController::download() aynan birinchi prompt tierni beradi.
                $file = $listing->tiers->where('tier', 'prompt')->whereNotNull('file_path')->first()?->file_path;

                return $file && Storage::disk('private')->exists($file);
            })
            ->values();

        if ($eligible->isEmpty()) {
            return null;
        }

        // Barqaror tanlov: bitta post doim bitta mahsulotni ko'rsatadi,
        // postlar esa mahsulotlar bo'ylab taqsimlanadi.
        $listing = $eligible[$post->id % $eligible->count()];

        $url = route('marketplace.show', [
            'listing' => $listing,
            'utm_source' => 'blog',
            'utm_medium' => 'post_block',
            'utm_campaign' => 'free_prompt',
            'utm_content' => 'post-'.$post->id,
        ]).'#tiers';

        return compact('listing', 'url');
    }
}
