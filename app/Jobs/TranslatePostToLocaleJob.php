<?php

namespace App\Jobs;

use App\Models\Post;
use App\Models\PostTranslation;
use App\Services\I18n\PostTranslator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Translate one post into one locale (task #837). Runs on the long-job queue
 * (connection redis_long, queue "translations"). Idempotent: if a current
 * translation exists it does nothing, so a retry/duplicate cannot double-bill.
 */
class TranslatePostToLocaleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 1200;
    public $tries = 1;

    public function __construct(public int $postId, public string $locale)
    {
        $this->onConnection(config('i18n.translate.connection'));
        $this->onQueue(config('i18n.translate.queue'));
    }

    public function handle(PostTranslator $translator): void
    {
        $key = "i18n:queued:{$this->postId}:{$this->locale}";
        try {
            $post = Post::find($this->postId);
            if (! $post || $post->status !== 'published' || $post->noindex) {
                return;
            }
            $existing = PostTranslation::where('post_id', $post->id)->where('locale', $this->locale)->first();
            if ($existing && $existing->status === 'published' && $existing->source_hash === PostTranslation::hashFor($post)) {
                return;
            }
            if (mb_strlen((string) $post->getRawOriginal('content')) > config('i18n.translate.max_chars')) {
                Log::info('i18n: post too long for automatic translation', ['post' => $post->id]);

                return;
            }
            $t = $translator->translate($post, $this->locale);
            Log::info('i18n: translated', ['post' => $post->id, 'locale' => $this->locale, 'status' => $t?->status]);
        } finally {
            Cache::forget($key);
        }
    }
}
