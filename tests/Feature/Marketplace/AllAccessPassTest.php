<?php

namespace Tests\Feature\Marketplace;

use App\Models\DigitalProduct;
use App\Models\MarketplaceListing;
use App\Models\ProductPurchase;
use App\Models\User;
use App\Services\AllAccessService;
use App\Services\LemonSqueezyService;
use Database\Seeders\AllAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllAccessPassTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private DigitalProduct $pass;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'lemon-squeezy.signing_secret' => 'test-secret',
            'services.lemonsqueezy.marketplace_variant_id' => '555000',
        ]);
        User::factory()->create();
        (new AllAccessSeeder())->run();
        $this->owner = User::query()->orderBy('id')->first();   // first user = first-party seller
        $this->pass = DigitalProduct::where('slug', DigitalProduct::ALL_ACCESS_SLUG)->firstOrFail();
    }

    private function listingWithTiers(array $tiers, ?User $seller = null): array
    {
        $seller ??= $this->owner;
        $listing = MarketplaceListing::factory()->for($seller, 'seller')->create();
        $out = [];
        foreach ($tiers as $tier => [$price, $file]) {
            $out[$tier] = DigitalProduct::factory()->tier($tier, $price)->create([
                'creator_id' => $seller->id, 'listing_id' => $listing->id,
                'lemonsqueezy_variant_id' => null, 'file_path' => $file,
                'is_free' => $price == 0,
            ]);
        }

        return $out + ['listing' => $listing];
    }

    private function payload(User $buyer, string $orderId, int $subtotal, string $event, bool $refunded): array
    {
        return [
            'meta' => ['event_name' => $event, 'custom_data' => [
                'product_id' => (string) $this->pass->id, 'user_id' => (string) $buyer->id,
                'billable_id' => (string) $buyer->id, 'billable_type' => $buyer->getMorphClass(),
            ]],
            'data' => ['type' => 'orders', 'id' => $orderId, 'attributes' => [
                'customer_id' => 77, 'identifier' => '104e18a2-d755-4d4b-80c4-a6c1dcbe1c10', 'order_number' => 1,
                'currency' => 'USD', 'subtotal' => $subtotal, 'discount_total' => 0, 'tax' => 0,
                'total' => $subtotal, 'tax_name' => null, 'status' => $refunded ? 'refunded' : 'paid', 'refunded' => $refunded,
                'refunded_at' => $refunded ? now()->toIso8601String() : null, 'created_at' => now()->toIso8601String(),
                'user_email' => $buyer->email,
                'first_order_item' => ['product_id' => 1, 'variant_id' => 555000],
                'urls' => ['receipt' => 'https://example.com/r'],
            ]],
        ];
    }

    private function payOrder(User $buyer, string $orderId = '9100', int $subtotal = 2900, string $event = 'order_created', bool $refunded = false): void
    {
        $body = json_encode($this->payload($buyer, $orderId, $subtotal, $event, $refunded));

        $this->call('POST', '/'.config('lemon-squeezy.path').'/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'test-secret'),
        ], $body)->assertOk();
    }

    public function test_seeder_is_idempotent_and_priced_in_range(): void
    {
        (new AllAccessSeeder())->run();

        $this->assertSame(1, DigitalProduct::where('tier', 'all_access')->count());
        $this->assertGreaterThanOrEqual(29, (float) $this->pass->price);
        $this->assertLessThanOrEqual(39, (float) $this->pass->price);
        $this->assertNull($this->pass->listing_id);
        $this->assertNull($this->pass->file_path);
        $this->assertSame('published', $this->pass->status);
    }

    public function test_checkout_uses_catch_all_variant_with_pass_price(): void
    {
        $buyer = User::factory()->create();
        $this->mock(LemonSqueezyService::class, function ($mock) {
            $mock->shouldReceive('createCheckout')->once()->withArgs(function ($data) {
                return $data['variant_id'] === '555000'
                    && $data['custom_price'] === (int) round($this->pass->price * 100)
                    && $data['checkout_data']['custom']['product_id'] === (string) $this->pass->id;
            })->andReturn('https://checkout.example/pass');
        });

        $this->actingAs($buyer)->post(route('digital-products.purchase', $this->pass))
            ->assertRedirect('https://checkout.example/pass');
        $this->assertSame(0, ProductPurchase::count(), 'no purchase before payment');
    }

    public function test_paid_webhook_unlocks_covered_products_only(): void
    {
        $a = $this->listingWithTiers(['prompt' => [0, 'p.md'], 'design' => [10, 'a-design.html'], 'bundle' => [13, 'a-bundle.zip']]);
        $b = $this->listingWithTiers(['design' => [7, 'b-design.html'], 'code' => [49, null]]);
        $stranger = User::factory()->create();
        $third = $this->listingWithTiers(['design' => [9, 'c-design.html']], $stranger);
        $draft = $this->listingWithTiers(['design' => [8, 'd-design.html']]);
        $draft['design']->update(['status' => 'archived']);

        $buyer = User::factory()->create();
        $bystander = User::factory()->create();
        $this->payOrder($buyer);

        $owned = ProductPurchase::where('user_id', $buyer->id)->pluck('digital_product_id')->all();
        $this->assertEqualsCanonicalizing(
            [$this->pass->id, $a['bundle']->id, $b['design']->id],
            $owned,
            'bundle preferred over design, one per listing; no prompt/code/third-party/archived'
        );
        $this->assertSame(0, ProductPurchase::where('user_id', $bystander->id)->count());

        $granted = ProductPurchase::where('user_id', $buyer->id)->where('digital_product_id', $b['design']->id)->sole();
        $this->assertEquals(0, $granted->amount);
        $this->assertEquals(0, $granted->creator_revenue);
        $this->assertSame('9100', $granted->lemonsqueezy_order_id);
        $this->assertSame(10, (int) $granted->download_limit);

        // Pass sale itself pays nobody twice and counts no phantom listing sale.
        $this->assertSame(0, (int) $a['listing']->fresh()->sales_count);
        $this->assertSame(0, (int) $b['listing']->fresh()->sales_count);
        $this->assertSame(1, \App\Models\BloggerEarning::count());
    }

    public function test_sync_is_idempotent_and_picks_up_products_added_later(): void
    {
        $a = $this->listingWithTiers(['design' => [10, 'a.html']]);
        $buyer = User::factory()->create();
        $this->payOrder($buyer);
        $svc = app(AllAccessService::class);

        $this->assertSame(0, $svc->sync($buyer));
        $this->assertSame(0, $svc->sync($buyer));
        $this->assertSame(2, ProductPurchase::where('user_id', $buyer->id)->count());

        $later = $this->listingWithTiers(['bundle' => [16, 'later.zip']]);
        $this->actingAs($buyer)->get(route('digital-products.download-index'))->assertOk();

        $this->assertTrue(ProductPurchase::where('user_id', $buyer->id)
            ->where('digital_product_id', $later['bundle']->id)->exists());
        $this->assertSame(3, ProductPurchase::where('user_id', $buyer->id)->count());
    }

    public function test_webhook_replay_creates_no_duplicates(): void
    {
        $this->listingWithTiers(['design' => [10, 'a.html']]);
        $buyer = User::factory()->create();
        $this->payOrder($buyer);
        // Lemon Squeezy retry reaching our listener a second time.
        (new \App\Listeners\HandleLemonSqueezyWebhook())->handle(
            new \LemonSqueezy\Laravel\Events\WebhookHandled($this->payload($buyer, '9100', 2900, 'order_created', false))
        );

        $this->assertSame(2, ProductPurchase::where('user_id', $buyer->id)->count());
        $this->assertSame(1, \App\Models\BloggerEarning::count());
    }

    public function test_underpaid_order_unlocks_nothing(): void
    {
        $this->listingWithTiers(['design' => [10, 'a.html']]);
        $buyer = User::factory()->create();
        $this->payOrder($buyer, '9200', 700);

        $this->assertSame(0, ProductPurchase::count());
    }

    public function test_non_holder_gets_nothing_from_sync_or_download_pages(): void
    {
        $this->listingWithTiers(['design' => [10, 'a.html']]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('digital-products.download-index'))->assertOk();
        $this->actingAs($user)->get(route('digital-products.my-purchases'))->assertOk();

        $this->assertSame(0, ProductPurchase::count());
    }

    public function test_full_refund_revokes_pass_and_granted_rows_and_sync_does_not_regrant(): void
    {
        $this->listingWithTiers(['design' => [10, 'a.html']]);
        $buyer = User::factory()->create();
        $this->payOrder($buyer);
        $this->payOrder($buyer, '9100', 2900, 'order_refunded', true);

        $this->assertSame(0, ProductPurchase::where('status', 'completed')->count());
        $this->assertSame(2, ProductPurchase::where('status', 'refunded')->count());

        $this->assertSame(0, app(AllAccessService::class)->sync($buyer));
        $this->assertSame(0, ProductPurchase::where('status', 'completed')->count());
    }

    public function test_market_page_shows_honest_pass_block_and_owner_state(): void
    {
        $this->listingWithTiers(['design' => [10, 'a.html']]);
        $buyer = User::factory()->create();

        $this->get(route('marketplace.index'))
            ->assertOk()
            ->assertSee('All Access')
            ->assertSee('for as long as this marketplace is online')
            ->assertSee('Not included')
            ->assertSee('(1 today)');

        $this->get(route('marketplace.index', ['category' => 'saas']))->assertDontSee('id="all-access"', false);

        $this->payOrder($buyer);
        $this->actingAs($buyer)->get(route('marketplace.index'))->assertSee('You own this');
    }

    public function test_pass_is_not_listed_on_resources_and_its_page_redirects_to_market(): void
    {
        $this->get(route('digital-products.index'))->assertOk()->assertDontSee('NextGenBeing All Access');
        $this->get(route('digital-products.show', $this->pass))
            ->assertRedirect(route('marketplace.index').'#all-access');
    }

    public function test_repurchase_after_refund_regrants_and_purchase_route_syncs_first(): void
    {
        $a = $this->listingWithTiers(['design' => [10, 'a.html']]);
        $buyer = User::factory()->create();
        $this->payOrder($buyer, '9100');
        $this->payOrder($buyer, '9100', 2900, 'order_refunded', true);
        // Second order handled via the listener (the package's own orders table dedupes the webhook identifier).
        (new \App\Listeners\HandleLemonSqueezyWebhook())->handle(
            new \LemonSqueezy\Laravel\Events\WebhookHandled($this->payload($buyer, '9101', 2900, 'order_created', false))
        );

        $this->assertSame(2, ProductPurchase::where('user_id', $buyer->id)->where('status', 'completed')
            ->where('lemonsqueezy_order_id', '9101')->count());

        // A product added later is claimed via purchase() without any checkout.
        $later = $this->listingWithTiers(['design' => [12, 'later.html']]);
        $this->mock(LemonSqueezyService::class)->shouldNotReceive('createCheckout');
        $this->actingAs($buyer)->post(route('digital-products.purchase', $later['design']))
            ->assertRedirect(route('digital-products.download-index'));
        $this->assertTrue(ProductPurchase::where('user_id', $buyer->id)
            ->where('digital_product_id', $later['design']->id)->where('status', 'completed')->exists());
    }

    public function test_free_checkout_order_unlocks_nothing(): void
    {
        $this->listingWithTiers(['design' => [10, 'a.html']]);
        $buyer = User::factory()->create();
        $body = $this->payload($buyer, '9300', 2900, 'order_created', false);
        $body['data']['attributes']['total'] = 0;
        (new \App\Listeners\HandleLemonSqueezyWebhook())->handle(new \LemonSqueezy\Laravel\Events\WebhookHandled($body));

        $this->assertSame(0, ProductPurchase::count());
    }

    public function test_sync_command_installs_the_pass(): void
    {
        DigitalProduct::where('tier', 'all_access')->forceDelete();
        $this->artisan('marketplace:sync-listings')->assertSuccessful();

        $this->assertSame(1, DigitalProduct::where('slug', DigitalProduct::ALL_ACCESS_SLUG)->count());
    }
}
