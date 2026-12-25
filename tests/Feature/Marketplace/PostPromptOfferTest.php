<?php

namespace Tests\Feature\Marketplace;

use App\Models\DigitalProduct;
use App\Models\MarketplaceListing;
use App\Models\Post;
use App\Models\Tag;
use App\Services\PostPromptOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostPromptOfferTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(string $tag): Post
    {
        $post = Post::factory()->create(['status' => 'published', 'published_at' => now()]);
        $post->tags()->attach(Tag::firstOrCreate(['slug' => $tag], ['name' => $tag, 'is_active' => true]));

        return $post->load('tags');
    }

    private function listing(bool $withFile = true): MarketplaceListing
    {
        $listing = MarketplaceListing::factory()->create(['thumbnail' => 'marketplace/poster.jpg']);
        DigitalProduct::factory()->tier('prompt', 0)->create([
            'listing_id' => $listing->id,
            'file_path' => "prompts/{$listing->slug}.md",
        ]);
        if ($withFile) {
            Storage::disk('private')->put("prompts/{$listing->slug}.md", 'prompt');
        }

        return $listing;
    }

    public function test_mos_tegli_postga_utm_bilan_taklif_beriladi(): void
    {
        Storage::fake('private');
        $listing = $this->listing();
        $post = $this->makePost('design');

        $offer = app(PostPromptOffer::class)->for($post);

        $this->assertSame($listing->id, $offer['listing']->id);
        $this->assertStringContainsString('utm_content=post-'.$post->id, $offer['url']);
        $this->assertStringEndsWith('#tiers', $offer['url']);
        $this->get(route('posts.show', $post->slug))->assertOk()->assertSee('Get the prompt free');
    }

    public function test_boshqa_mavzuda_blok_yoq(): void
    {
        Storage::fake('private');
        $this->listing();
        $post = $this->makePost('business');

        $this->assertNull(app(PostPromptOffer::class)->for($post));
        $this->get(route('posts.show', $post->slug))->assertOk()->assertDontSee('Get the prompt free');
    }

    public function test_prompt_fayli_yoq_listing_taklif_qilinmaydi(): void
    {
        Storage::fake('private');
        $this->listing(withFile: false);

        $this->assertNull(app(PostPromptOffer::class)->for($this->makePost('design')));
    }
}
