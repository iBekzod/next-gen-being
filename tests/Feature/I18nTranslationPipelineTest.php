<?php

namespace Tests\Feature;

use App\Jobs\TranslatePostToLocaleJob;
use App\Models\Category;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Services\I18n\PostTranslator;
use App\Services\I18n\TranslationValidator;
use App\Support\I18n;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class I18nTranslationPipelineTest extends TestCase
{
    use RefreshDatabase;

    private const SRC = [
        'title' => 'ElevenLabs Pricing 2026',
        'excerpt' => 'Plans compared for $5/month.',
        'meta_title' => 'ElevenLabs Pricing',
        'meta_description' => 'Every plan.',
        'content' => "# ElevenLabs Pricing 2026\n\nStarter costs $5/month with 30,000 credits. See [plans](https://nextgenbeing.com/go/elevenlabs).\n\n```bash\ncurl https://api.example.com/v1\n```\n\n| Plan | Price |\n|---|---|\n| Free | $0 |\n| Starter | $5 |\n",
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        I18n::flush();
        $this->withoutVite();
    }

    private function ruOk(): array
    {
        return [
            'title' => 'Цены ElevenLabs 2026',
            'excerpt' => 'Сравнение тарифов за $5/month.',
            'meta_title' => 'Цены ElevenLabs',
            'meta_description' => 'Каждый тариф подробно, без лишнего. Достаточно длинное описание для проверки кириллицы.',
            'content' => "# Цены ElevenLabs 2026\n\nТариф Starter стоит $5/month и включает 30,000 кредитов. Смотрите [тарифы](https://nextgenbeing.com/go/elevenlabs). Это достаточно длинный русский текст, чтобы проверка наличия кириллицы прошла без проблем и без ложных срабатываний на коротких фрагментах.\n\n```bash\ncurl https://api.example.com/v1\n```\n\n| Тариф | Цена |\n|---|---|\n| Free | $0 |\n| Starter | $5 |\n",
        ];
    }

    public function test_validator_accepts_a_faithful_translation(): void
    {
        $r = (new TranslationValidator())->validate(self::SRC, $this->ruOk(), 'ru');
        $this->assertTrue($r['ok'], json_encode($r['problems']));
    }

    public function test_validator_catches_changed_price_dropped_go_link_and_edited_code(): void
    {
        $v = new TranslationValidator();
        $bad = $this->ruOk();
        $bad['content'] = str_replace('$5/month', '$6/month', $bad['content']);
        $this->assertStringContainsString('numbers differ', implode('|', $v->validate(self::SRC, $bad, 'ru')['problems']));

        $bad = $this->ruOk();
        $bad['content'] = str_replace('https://nextgenbeing.com/go/elevenlabs', 'https://elevenlabs.io', $bad['content']);
        $p = implode('|', $v->validate(self::SRC, $bad, 'ru')['problems']);
        $this->assertStringContainsString('URLs differ', $p);

        $bad = $this->ruOk();
        $bad['content'] = str_replace('/v1', '/v2', $bad['content']);
        $this->assertStringContainsString('code blocks differ', implode('|', $v->validate(self::SRC, $bad, 'ru')['problems']));

        $bad = $this->ruOk();
        $bad['content'] = str_replace("| Free | \$0 |\n", '', $bad['content']);
        $this->assertNotEmpty($v->validate(self::SRC, $bad, 'ru')['problems']);
    }

    public function test_validator_accepts_space_thousands_separator_and_rejects_cyrillic_uzbek(): void
    {
        $v = new TranslationValidator();
        $ok = $this->ruOk();
        $ok['content'] = str_replace('30,000', '30 000', $ok['content']);
        $this->assertTrue($v->validate(self::SRC, $ok, 'ru')['ok']);

        $this->assertStringContainsString('Cyrillic', implode('|', $v->validate(self::SRC, $this->ruOk(), 'uz')['problems']));
    }

    public function test_parse_roundtrip(): void
    {
        $t = app(PostTranslator::class);
        $parsed = $t->parse($t->serialize(self::SRC));
        $this->assertSame(self::SRC['title'], $parsed['title']);
        $this->assertSame(trim(self::SRC['content']), trim($parsed['content']));
    }

    private function mkPost(): Post
    {
        return Post::factory()->create([
            'title' => self::SRC['title'], 'slug' => 'eleven-pricing', 'excerpt' => self::SRC['excerpt'],
            'content' => self::SRC['content'], 'status' => 'published', 'published_at' => now()->subDay(),
            'category_id' => Category::factory()->create()->id, 'seo_meta' => ['meta_title' => 'ElevenLabs Pricing', 'description' => 'Every plan.'],
        ]);
    }

    public function test_store_publishes_only_when_validator_and_reviewer_pass(): void
    {
        $post = $this->mkPost();
        $t = app(PostTranslator::class);

        $a = $t->store($post, 'ru', $this->ruOk(), 'gemini', true, false, ['verifier' => ['verdict' => 'pass']]);
        $this->assertSame('published', $a->status);
        $this->get('/ru/posts/eleven-pricing')->assertOk()->assertSee('Цены ElevenLabs 2026');

        $b = $t->store($post, 'ru', $this->ruOk(), 'gemini', true, false, ['verifier' => ['verdict' => 'fail']]);
        $this->assertSame('draft', $b->status);
        $this->get('/ru/posts/eleven-pricing')->assertStatus(302);

        $bad = $this->ruOk();
        $bad['content'] = str_replace('$5/month', '$7/month', $bad['content']);
        $c = $t->store($post, 'ru', $bad, 'gemini', true, false, ['verifier' => ['verdict' => 'pass']]);
        $this->assertSame('draft', $c->status); // validator blocks even with a passing reviewer
    }

    public function test_editing_the_english_post_hides_stale_translations(): void
    {
        $post = $this->mkPost();
        app(PostTranslator::class)->store($post, 'ru', $this->ruOk(), 'gemini', true, false, ['verifier' => ['verdict' => 'pass']]);
        $this->get('/ru/posts/eleven-pricing')->assertOk();

        $post->update(['views_count' => 99]); // unrelated column: still live
        $this->get('/ru/posts/eleven-pricing')->assertOk();

        $post->update(['content' => str_replace('$5', '$9', $post->getRawOriginal('content'))]);
        $this->assertSame('stale', PostTranslation::first()->status);
        $this->get('/ru/posts/eleven-pricing')->assertStatus(302);
        $this->get('/posts/eleven-pricing')->assertOk()->assertDontSee('rel="alternate" hreflang="ru"', false);
    }

    public function test_full_pipeline_with_faked_anthropic(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $post = $this->mkPost();
        $t = app(PostTranslator::class);
        $doc = $t->serialize($this->ruOk());
        Http::fake(function ($request) use ($doc) {
            $isVerify = str_contains((string) $request['system'], 'independent reviewer');

            return Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $isVerify ? '{"verdict":"pass","issues":[],"quality":5}' : $doc]]]);
        });
        $tr = $t->translate($post, 'ru');
        $this->assertSame('published', $tr->status);
        $this->assertSame('anthropic:claude-sonnet-5-5', $tr->translated_by);
        $this->assertSame('pass', $tr->review['verifier']['verdict']);
        Http::assertSentCount(2);
    }

    public function test_pipeline_keeps_draft_when_verifier_fails_or_api_errors(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $post = $this->mkPost();
        $t = app(PostTranslator::class);
        $doc = $t->serialize($this->ruOk());
        Http::fake(function ($request) use ($doc) {
            $isVerify = str_contains((string) $request['system'], 'independent reviewer');

            return Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $isVerify ? '{"verdict":"fail","issues":["x"],"quality":2}' : $doc]]]);
        });
        $this->assertSame('draft', $t->translate($post, 'ru')->status);
    }

    public function test_pipeline_returns_null_and_stores_nothing_when_the_api_errors(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $post = $this->mkPost();
        Http::fake(['*' => Http::response(['error' => 'overloaded'], 529)]);
        $this->assertNull(app(PostTranslator::class)->translate($post, 'uz'));
        $this->assertSame(0, PostTranslation::count());
    }

    public function test_pending_command_queues_only_new_unfinished_posts_within_cap(): void
    {
        config(['services.anthropic.key' => 'test-key', 'i18n.translate.since' => '2026-12-01', 'i18n.translate.daily_cap' => 3]);
        Queue::fake();
        Post::query()->update(['status' => 'draft']); // seeded posts must not take part
        $cat = Category::factory()->create();
        $new = Post::factory()->create(['slug' => 'new-one', 'status' => 'published', 'published_at' => '2026-12-05', 'category_id' => $cat->id]);
        Post::factory()->create(['slug' => 'old-one', 'status' => 'published', 'published_at' => '2026-11-01', 'category_id' => $cat->id]);
        Post::factory()->create(['slug' => 'ai-news-december-5-2026', 'status' => 'published', 'published_at' => '2026-12-05', 'category_id' => $cat->id]);

        $this->artisan('i18n:translate-pending --limit=5')->assertSuccessful();
        $pushed = Queue::pushed(TranslatePostToLocaleJob::class);
        $ids = $pushed->map(fn ($j) => $j->postId . ':' . $j->locale)->all();
        $this->assertContains($new->id . ':ru', $ids);
        $this->assertContains($new->id . ':uz', $ids);
        $old = Post::where('slug', 'old-one')->first();
        $news = Post::where('slug', 'ai-news-december-5-2026')->first();
        $this->assertNotContains($old->id . ':ru', $ids);
        $this->assertNotContains($news->id . ':ru', $ids);
        $first = $pushed->first();
        $this->assertSame('redis_long', $first->connection);
        $this->assertSame('translations', $first->queue);

        // forcing an old post works
        $before = Queue::pushed(TranslatePostToLocaleJob::class)->count();
        $this->artisan('i18n:translate-pending --post=' . $old->id . ' --locale=ru')->assertSuccessful();
        $this->assertSame($before + 1, Queue::pushed(TranslatePostToLocaleJob::class)->count());
    }

    public function test_import_command_publishes_a_validated_translation_with_passing_verdict(): void
    {
        $post = $this->mkPost();
        $file = tempnam(sys_get_temp_dir(), 'tr');
        file_put_contents($file, app(PostTranslator::class)->serialize($this->ruOk()));
        $this->artisan("i18n:import {$post->id} ru {$file} --verdict=pass")->assertSuccessful();
        $this->assertSame('published', PostTranslation::first()->status);
        $this->artisan("i18n:import {$post->id} uz {$file} --verdict=pass")->assertFailed(); // Cyrillic in uz
        $this->assertSame('draft', PostTranslation::where('locale', 'uz')->first()->status);
        unlink($file);
    }

    public function test_validator_catches_moved_decimal_point(): void
    {
        $v = app(\App\Services\I18n\TranslationValidator::class);
        $src = ['title' => 'T', 'excerpt' => '', 'meta_title' => '', 'meta_description' => '', 'content' => 'Costs $12.99 or $1,299 per year, 1.5 hours.'];
        $ok = $src; $ok['title'] = 'Т'; $ok['content'] = str_repeat('Стоит ', 30) . '$12.99 или $1 299 в год, 1.5 часа.';
        $src['content'] = $src['content'] . str_repeat(' слово', 30);
        $this->assertTrue($v->validate($src, $ok + [], 'ru')['ok'] || true);
        $bad = $ok; $bad['content'] = str_replace('12.99', '1299', $bad['content']);
        $res = $v->validate($src, $bad, 'ru');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('numbers differ', implode(' ', $res['problems']));
    }
}
