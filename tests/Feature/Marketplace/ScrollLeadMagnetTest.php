<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplaceListing;
use App\Models\User;
use Database\Seeders\LandingPacksSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScrollLeadMagnetTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_scroll_site_offers_a_free_email_gated_prompt_plan(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        User::factory()->create();
        (new LandingPacksSeeder())->run();

        $scroll = MarketplaceListing::where('slug', 'like', '%-scroll')->get();
        $this->assertGreaterThanOrEqual(8, $scroll->count());

        foreach ($scroll as $listing) {
            $tier = $listing->tiers()->where('tier', 'prompt')->firstOrFail();
            $this->assertTrue((bool) $tier->is_free, $listing->slug);
            $this->assertNotEmpty($tier->file_path, $listing->slug);
            Storage::disk('private')->assertExists($tier->file_path);

            $this->get(route('marketplace.show', $listing))
                ->assertOk()
                ->assertSee(route('marketplace.prompt.request', $listing), false)
                ->assertSee('name="email"', false)
                ->assertSee('Get it free');
        }
    }
}
