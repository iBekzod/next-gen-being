<?php

namespace Tests\Feature\Content;

use App\Console\Commands\UnlinkGoLinksCommand;
use App\Models\Category;
use App\Models\OutboundClick;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Services\Content\RelatedPosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AffiliateGrowthTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/129.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'affiliate.links.elevenlabs.url' => 'https://try.elevenlabs.io/abc',
            'affiliate.links.namecheap.url' => 'https://namecheap.pxf.io/k430x3',
            'affiliate.links.make.url' => null,
        ]);
    }

    private function mkPost(string $title, string $content, int $cat, array $tags = [], int $views = 0): Post
    {
        $p = Post::factory()->create([
            'title' => $title, 'content' => $content, 'status' => 'published',
            'published_at' => now()->subDay(), 'category_id' => $cat, 'views_count' => $views,
        ]);
        foreach ($tags as $t) {
            $p->tags()->attach(Tag::firstOrCreate(['slug' => $t], ['name' => $t])->id);
        }

        return $p;
    }

    public function test_sub_id_is_appended_for_impact_and_partnerstack(): void
    {
        $post = $this->mkPost('x', 'y', Category::factory()->create()->id);

        $r = $this->withHeaders(['User-Agent' => self::UA])->get('/go/namecheap?p=' . $post->id);
        $click = OutboundClick::sole();
        $r->assertRedirect('https://namecheap.pxf.io/k430x3?subId1=p' . $post->id . 'c' . $click->id);

        OutboundClick::query()->delete();
        $r = $this->withHeaders(['User-Agent' => self::UA])->get('/go/elevenlabs');
        $click = OutboundClick::sole();
        $r->assertRedirect('https://try.elevenlabs.io/abc?sid=p0c' . $click->id);
    }

    public function test_sub_id_keeps_existing_query_and_fragment(): void
    {
        config(['affiliate.links.elevenlabs.url' => 'https://try.elevenlabs.io/abc?x=1#top']);
        $r = $this->withHeaders(['User-Agent' => self::UA])->get('/go/elevenlabs');
        $r->assertRedirect('https://try.elevenlabs.io/abc?x=1&sid=p0c' . OutboundClick::sole()->id . '#top');
    }

    public function test_bot_and_homepage_fallback_get_no_sub_id(): void
    {
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get('/go/elevenlabs')
            ->assertRedirect('https://try.elevenlabs.io/abc');

        config(['affiliate.links.namecheap.url' => null]);
        $this->withHeaders(['User-Agent' => self::UA])->get('/go/namecheap')
            ->assertRedirect('https://www.namecheap.com');
    }

    public function test_related_posts_prefers_same_program_cluster_then_shared_tags_not_category_noise(): void
    {
        $voice = Category::factory()->create()->id;
        $devops = Category::factory()->create()->id;

        $main = $this->mkPost('Namecheap vs Cloudflare Registrar', 'Use [Namecheap](https://nextgenbeing.com/go/namecheap)', $devops, ['domains', 'dns']);
        $k8s = $this->mkPost('Kubernetes autoscaling', 'no links', $devops, [], 9000);        // same category, no shared tag
        $dnsPost = $this->mkPost('DNS records explained', 'no links', $voice, ['dns'], 10);    // shared tag, other category
        $sibling = $this->mkPost('Namecheap alternatives', 'Try [Namecheap](/go/namecheap)', $devops, ['domains']);

        $ids = app(RelatedPosts::class)->ranked($main, 6)->pluck('id')->all();

        $this->assertSame($sibling->id, $ids[0]);
        $this->assertContains($dnsPost->id, $ids);
        $this->assertNotContains($k8s->id, $ids);
    }

    public function test_non_affiliate_post_still_falls_back_to_category(): void
    {
        $cat = Category::factory()->create()->id;
        $a = $this->mkPost('A', 'plain', $cat);
        $b = $this->mkPost('B', 'plain', $cat);

        $this->assertSame([$b->id], app(RelatedPosts::class)->ranked($a, 6)->pluck('id')->all());
    }

    public function test_program_without_referral_url_is_not_a_cluster(): void
    {
        $p = $this->mkPost('Zap', 'See [Make](https://nextgenbeing.com/go/make)', Category::factory()->create()->id);
        $this->assertNull(app(RelatedPosts::class)->affiliateSlug($p));
    }

    public function test_first_screen_cta_renders_with_comparison_links_before_content(): void
    {
        $cat = Category::factory()->create()->id;
        $cmp = $this->mkPost('ElevenLabs vs OpenAI TTS: Pricing', 'Pick [ElevenLabs](/go/elevenlabs)', $cat, ['tts'], 50);
        $guide = $this->mkPost('Build a voice agent', "# Hi\n\nBody [ElevenLabs](https://nextgenbeing.com/go/elevenlabs)", $cat, ['tts']);

        $html = $this->get('/posts/' . $guide->slug)->assertOk()->getContent();

        $this->assertStringContainsString('data-affiliate-cta="elevenlabs"', $html);
        $this->assertStringContainsString('/go/elevenlabs?p=' . $guide->id, $html);
        $this->assertStringContainsString('/posts/' . $cmp->slug, $html);
        $this->assertLessThan(strpos($html, 'Body'), strpos($html, 'data-affiliate-cta'));
    }

    public function test_no_cta_on_post_without_live_affiliate_link(): void
    {
        $p = $this->mkPost('Plain', "Body [Make](https://nextgenbeing.com/go/make)", Category::factory()->create()->id);
        $this->get('/posts/' . $p->slug)->assertOk()->assertDontSee('data-affiliate-cta', false);
    }

    public function test_unlink_go_links_turns_markdown_into_plain_text(): void
    {
        [$out, $n] = UnlinkGoLinksCommand::unlink(
            "| [Make Core](https://nextgenbeing.com/go/make), $9 | use [Zapier](https://nextgenbeing.com/go/zapier) and [ElevenLabs](https://nextgenbeing.com/go/elevenlabs) and [Makefile](/go/makefile)",
            ['make', 'zapier']
        );

        $this->assertSame(2, $n);
        $this->assertStringContainsString('| Make Core, $9 | use Zapier and [ElevenLabs](https://nextgenbeing.com/go/elevenlabs)', $out);
        $this->assertStringContainsString('[Makefile](/go/makefile)', $out);
    }
}
