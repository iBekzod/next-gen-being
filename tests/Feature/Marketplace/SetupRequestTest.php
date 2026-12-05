<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplaceListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SetupRequestTest extends TestCase
{
    use RefreshDatabase;

    private const LEAD = ['business' => 'Cafe <Bon>', 'contact' => '@owner', 'deadline' => '2 weeks'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'telemetry.telegram.token' => 'test-token',
            'telemetry.telegram.chat_id' => '1',
            'setup_service.slugs' => ['offered'],
        ]);
    }

    private function listing(string $slug): MarketplaceListing
    {
        return MarketplaceListing::factory()->create([
            'slug' => $slug, 'status' => 'published', 'published_at' => now(),
        ]);
    }

    public function test_block_shows_only_on_trial_listings(): void
    {
        $this->get(route('marketplace.show', $this->listing('offered')))->assertSee('Request setup');
        $this->get(route('marketplace.show', $this->listing('other')))->assertDontSee('Request setup');
    }

    public function test_lead_is_sent_to_telegram_escaped(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->post(route('marketplace.setup.request', $this->listing('offered')), self::LEAD)
            ->assertSessionHas('setup_success');

        Http::assertSent(fn ($r) => str_contains($r['text'], 'Cafe &lt;Bon&gt;') && str_contains($r['text'], '@owner'));
    }

    public function test_failed_delivery_is_not_reported_as_success(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response([], 500)]);

        $this->post(route('marketplace.setup.request', $this->listing('offered')), self::LEAD)
            ->assertSessionHas('setup_error')
            ->assertSessionMissing('setup_success');
    }

    public function test_honeypot_invalid_input_and_other_listings_send_nothing(): void
    {
        Http::fake();
        $offered = $this->listing('offered');

        $this->post(route('marketplace.setup.request', $offered), self::LEAD + ['website' => 'spam']);
        $this->post(route('marketplace.setup.request', $offered), [])
            ->assertSessionHasErrorsIn('setup', ['business', 'contact', 'deadline']);
        $this->post(route('marketplace.setup.request', $this->listing('other')), self::LEAD)->assertNotFound();

        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.telegram.org'));
    }
}
