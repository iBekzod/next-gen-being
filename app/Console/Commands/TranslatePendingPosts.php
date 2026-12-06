<?php

namespace App\Console\Commands;

use App\Jobs\TranslatePostToLocaleJob;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Services\I18n\PostTranslator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Queue ru/uz translations for new (or changed) published posts (task #837).
 * Scheduled hourly; --post=ID forces specific posts (also older ones).
 */
class TranslatePendingPosts extends Command
{
    protected $signature = 'i18n:translate-pending
        {--post=* : Post ids to translate regardless of date}
        {--locale=* : Limit to these locales (default: config i18n.translate.locales)}
        {--limit=2 : Max jobs to queue in this run}
        {--now : Translate inline instead of queueing}
        {--dry-run : List what would be queued}';

    protected $description = 'Queue Russian/Uzbek translations for published posts that have none (or a stale one)';

    public function handle(): int
    {
        if (! PostTranslator::enabled()) {
            $this->warn('Auto translation disabled (no ANTHROPIC key or I18N_AUTO_TRANSLATE=false).');

            return self::SUCCESS;
        }
        $locales = $this->option('locale') ?: config('i18n.translate.locales');
        $limit = (int) $this->option('limit');
        $forced = array_map('intval', $this->option('post'));

        $q = Post::published()->where('noindex', false)->whereNull('base_post_id');
        if ($forced) {
            $q->whereIn('id', $forced);
        } else {
            $q->where('published_at', '>=', config('i18n.translate.since'))
                ->where('slug', 'not like', 'ai-news-%');
            $left = (int) config('i18n.translate.daily_cap') - PostTranslation::where('translated_by', 'like', 'anthropic:%')
                ->where('created_at', '>=', now()->startOfDay())->count();
            if ($left <= 0) {
                $this->info('Daily cap reached.');

                return self::SUCCESS;
            }
            $limit = min($limit, $left);
        }

        $queued = 0;
        foreach ($q->orderBy('published_at')->get(['id', 'slug', 'content', 'title', 'excerpt', 'published_at']) as $post) {
            foreach ($locales as $locale) {
                if ($queued >= $limit) {
                    break 2;
                }
                $t = PostTranslation::where('post_id', $post->id)->where('locale', $locale)->first();
                if ($t && $t->status === 'published') {
                    continue;
                }
                if ($t && $t->status === 'draft' && ! $forced) {
                    continue; // failed review once: needs a human, do not loop on it
                }
                if (! Cache::add("i18n:queued:{$post->id}:{$locale}", 1, now()->addHours(2))) {
                    continue;
                }
                $this->line(($this->option('dry-run') ? '[dry] ' : '') . "post {$post->id} -> {$locale} ({$post->slug})");
                if (! $this->option('dry-run')) {
                    $this->option('now')
                        ? TranslatePostToLocaleJob::dispatchSync($post->id, $locale)
                        : TranslatePostToLocaleJob::dispatch($post->id, $locale);
                } else {
                    Cache::forget("i18n:queued:{$post->id}:{$locale}");
                }
                $queued++;
            }
        }
        $this->info("Queued: $queued");

        return self::SUCCESS;
    }
}
