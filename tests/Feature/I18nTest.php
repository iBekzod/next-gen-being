<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Support\I18n;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class I18nTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
        I18n::flush();
        config(['app.url' => 'http://localhost']);
    }

    private function mkPost(string $slug = 'hello-world', array $extra = []): Post
    {
        return Post::factory()->create(array_merge([
            'title' => 'Hello World', 'slug' => $slug, 'status' => 'published',
            'excerpt' => 'English excerpt that is long enough to be a real excerpt for the card.',
            'content' => "## Intro\n\nPrice is $12/mo. See [ElevenLabs](/go/elevenlabs).\n\n## More\n\nText.",
            'published_at' => now()->subDay(), 'category_id' => Category::factory()->create()->id,
        ], $extra));
    }

    private function tr(Post $p, string $locale = 'ru', array $extra = []): PostTranslation
    {
        return PostTranslation::create(array_merge([
            'post_id' => $p->id, 'locale' => $locale, 'status' => 'published',
            'title' => $locale === 'ru' ? 'Привет мир' : 'Salom dunyo',
            'excerpt' => $locale === 'ru' ? 'Русское описание.' : 'Oʻzbekcha tavsif.',
            'content' => "## Введение\n\nЦена $12/мес. См. [ElevenLabs](/go/elevenlabs).\n\n## Ещё\n\nТекст.",
            'meta_title' => $locale === 'ru' ? 'Привет мир - SEO' : 'Salom - SEO',
        ], $extra));
    }

    public function test_english_urls_are_unchanged_and_have_no_prefix(): void
    {
        $p = $this->mkPost();
        $r = $this->get('/posts/hello-world')->assertOk();
        $r->assertSee('<link rel="canonical" href="http://localhost/posts/hello-world">', false);
        $r->assertSee('lang="en"', false);
        $r->assertSee('Hello World');
        $r->assertDontSee('rel="alternate" hreflang', false); // no translation yet: no alternates
    }

    public function test_translated_post_serves_under_prefix_with_alternates(): void
    {
        $p = $this->mkPost();
        $this->tr($p, 'ru');

        $ru = $this->get('/ru/posts/hello-world')->assertOk();
        $ru->assertSee('lang="ru"', false);
        $ru->assertSee('Привет мир');
        $ru->assertSee('Введение');
        $ru->assertSee('<link rel="canonical" href="http://localhost/ru/posts/hello-world">', false);
        $ru->assertSee('<meta property="og:locale" content="ru_RU">', false);
        $ru->assertSee('<link rel="alternate" hreflang="en" href="http://localhost/posts/hello-world">', false);
        $ru->assertSee('<link rel="alternate" hreflang="ru" href="http://localhost/ru/posts/hello-world">', false);
        $ru->assertSee('<link rel="alternate" hreflang="x-default" href="http://localhost/posts/hello-world">', false);
        $ru->assertDontSee('rel="alternate" hreflang="uz"', false); // no uz translation

        $en = $this->get('/posts/hello-world')->assertOk();
        $en->assertSee('<link rel="canonical" href="http://localhost/posts/hello-world">', false);
        $en->assertSee('rel="alternate" hreflang="ru" href="http://localhost/ru/posts/hello-world"', false);
        $en->assertSee('hreflang="x-default" href="http://localhost/posts/hello-world"', false);
        $en->assertSee('Hello World');
        $en->assertDontSee('Привет мир - SEO');
    }

    public function test_untranslated_post_redirects_to_english(): void
    {
        $this->mkPost();
        $this->get('/ru/posts/hello-world')->assertStatus(302)->assertRedirect('http://localhost/posts/hello-world');
        $this->get('/uz/posts/hello-world')->assertStatus(302)->assertRedirect('http://localhost/posts/hello-world');
    }

    public function test_draft_translation_is_not_served(): void
    {
        $p = $this->mkPost();
        $this->tr($p, 'ru', ['status' => 'draft']);
        $this->get('/ru/posts/hello-world')->assertStatus(302);
        $this->get('/posts/hello-world')->assertDontSee('rel="alternate" hreflang="ru"', false);
    }

    public function test_non_localizable_prefix_paths_301_to_unprefixed(): void
    {
        $this->get('/ru/market')->assertStatus(301)->assertRedirect('http://localhost/market');
        $this->get('/ru/login')->assertStatus(301);
        $this->get('/en/posts')->assertStatus(301)->assertRedirect('http://localhost/posts');
        $this->get('/ru/posts/create')->assertStatus(301);
        $this->get('/ru/go/elevenlabs')->assertStatus(301);
    }

    public function test_home_and_index_pages_exist_in_every_language(): void
    {
        foreach (['ru', 'uz'] as $l) {
            $this->get("/$l")->assertOk()->assertSee("lang=\"$l\"", false)
                ->assertSee('<link rel="canonical" href="http://localhost/' . $l . '">', false)
                ->assertSee('hreflang="x-default" href="http://localhost"', false);
            $this->get("/$l/posts")->assertOk()
                ->assertSee('<link rel="canonical" href="http://localhost/' . $l . '/posts">', false);
            $this->get("/$l/tutorials")->assertOk();
        }
        $this->get('/')->assertSee('hreflang="uz" href="http://localhost/uz"', false);
    }

    public function test_ui_strings_are_translated_and_fall_back_to_english(): void
    {
        $this->get('/ru')->assertSee('Статьи'); // nav "Articles"
        $this->get('/uz')->assertSee('Maqolalar');
        $this->get('/')->assertSee('Articles')->assertDontSee('Статьи');
    }

    public function test_language_switcher_links_are_crawlable_and_post_aware(): void
    {
        $p = $this->mkPost();
        $this->tr($p, 'ru');
        $html = $this->get('/posts/hello-world')->assertOk()->getContent();
        $this->assertStringContainsString('href="http://localhost/ru/posts/hello-world" hreflang="ru"', $html);
        // uz has no translation of this post: falls back to the uz library
        $this->assertStringContainsString('href="http://localhost/uz/posts" hreflang="uz"', $html);
    }

    public function test_links_inside_localized_pages_are_prefixed_only_when_the_target_exists(): void
    {
        $a = $this->mkPost('translated-one');
        $this->mkPost('english-only');
        $this->tr($a);
        $this->assertSame('/ru/posts/translated-one', I18n::localizePath('/posts/translated-one', 'ru'));
        $this->assertSame('/posts/english-only', I18n::localizePath('/posts/english-only', 'ru'));
        $this->assertSame('/ru/posts', I18n::localizePath('/posts', 'ru'));
        $this->assertSame('/ru', I18n::localizePath('/', 'ru'));
        $this->assertSame('/ru/search?q=x', I18n::localizePath('/search?q=x', 'ru'));
        $this->assertSame('/market', I18n::localizePath('/market', 'ru'));
        $this->assertSame('/storage/a.png', I18n::localizePath('/storage/a.png', 'ru'));
        $this->assertSame('/go/elevenlabs', I18n::localizePath('/go/elevenlabs', 'ru'));
        $this->assertSame('/posts/translated-one', I18n::localizePath('/posts/translated-one', 'en'));
    }

    public function test_translation_never_leaks_into_the_english_model_or_gets_saved(): void
    {
        $p = $this->mkPost();
        $this->tr($p, 'ru');
        $this->get('/ru/posts/hello-world')->assertOk();
        // after a localized request the app locale is reset for the next test request
        $fresh = Post::find($p->id);
        $this->assertSame('Hello World', $fresh->getRawOriginal('title'));
    }

    public function test_go_links_survive_translation_untouched(): void
    {
        $p = $this->mkPost();
        $this->tr($p, 'ru');
        $this->get('/ru/posts/hello-world')->assertSee('/go/elevenlabs', false);
    }

    public function test_dynamic_sitemap_lists_language_variants_with_alternates(): void
    {
        $p = $this->mkPost();
        $this->tr($p, 'ru');
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>http://localhost/ru/posts/hello-world</loc>', $xml);
        $this->assertStringContainsString('hreflang="ru" href="http://localhost/ru/posts/hello-world"', $xml);
        $this->assertStringContainsString('hreflang="x-default" href="http://localhost/posts/hello-world"', $xml);
        $this->assertStringNotContainsString('/uz/posts/hello-world', $xml);
    }
}
