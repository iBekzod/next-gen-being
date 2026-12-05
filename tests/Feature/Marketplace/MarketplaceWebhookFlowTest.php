<?php


namespace Tests\Feature\Marketplace;

use App\Models\DigitalProduct;
use App\Models\MarketplaceListing;
use App\Models\ProductPurchase;
use App\Models\User;
use App\Services\LemonSqueezyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceWebhookFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_tier_can_be_downloaded_after_the_signed_webhook(): void
    {
        config([
            'lemon-squeezy.signing_secret' => 'test-secret',
            'services.lemonsqueezy.marketplace_variant_id' => '555000',
        ]);
        Storage::fake('private');
        Storage::disk('private')->put('deliverables/x/design.html', '<html></html>');

        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = MarketplaceListing::factory()->for($seller, 'seller')->create();
        $tier = DigitalProduct::factory()->tier('design', 7)->create([
            'creator_id' => $seller->id, 'listing_id' => $listing->id,
            'lemonsqueezy_variant_id' => null,
            'file_path' => 'deliverables/x/design.html',
        ]);

        // Capture exactly what we send to Lemon Squeezy; it echoes it back.
        $custom = null;
        $this->mock(LemonSqueezyService::class, function ($mock) use (&$custom) {
            $mock->shouldReceive('createCheckout')->once()->andReturnUsing(function ($data) use (&$custom) {
                $custom = $data['checkout_data']['custom'];

                return 'https://checkout.example/x';
            });
        });
        $this->actingAs($buyer)->post(route('digital-products.purchase', $tier));

        $body = json_encode([
            'meta' => ['event_name' => 'order_created', 'custom_data' => $custom],
            'data' => ['type' => 'orders', 'id' => '9001', 'attributes' => [
                'customer_id' => 77, 'identifier' => '104e18a2-d755-4d4b-80c4-a6c1dcbe1c10', 'order_number' => 1,
                'currency' => 'USD', 'subtotal' => 700, 'discount_total' => 0, 'tax' => 0,
                'total' => 700, 'tax_name' => null, 'status' => 'paid', 'refunded' => false,
                'refunded_at' => null, 'created_at' => now()->toIso8601String(),
                'user_email' => $buyer->email,
                'first_order_item' => ['product_id' => 1, 'variant_id' => 555000],
                'urls' => ['receipt' => 'https://example.com/r'],
            ]],
        ]);

        $send = fn () => $this->call('POST', '/' . config('lemon-squeezy.path') . '/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'test-secret'),
        ], $body);

        $send()->assertOk();

        $purchase = ProductPurchase::sole();
        $this->assertSame($buyer->id, (int) $purchase->user_id);

        $this->actingAs($buyer)
            ->get(route('digital-products.download', $purchase))
            ->assertOk()
            ->assertDownload();

        // A partial refund keeps access; a full refund revokes it.
        $refund = function (bool $full) use ($custom, $body) {
            $attributes = json_decode($body, true)['data']['attributes'];
            $body = json_encode([
                'meta' => ['event_name' => 'order_refunded', 'custom_data' => $custom],
                'data' => ['type' => 'orders', 'id' => '9001', 'attributes' => array_merge($attributes, [
                    'status' => $full ? 'refunded' : 'partial_refund', 'refunded' => $full,
                    'refunded_at' => now()->toIso8601String(),
                ])],
            ]);

            $this->call('POST', '/' . config('lemon-squeezy.path') . '/webhook', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'test-secret'),
            ], $body)->assertOk();
        };

        $refund(false);
        $this->assertSame('completed', $purchase->fresh()->status);

        $refund(true);
        $this->assertSame('refunded', $purchase->fresh()->status);
        $this->assertFalse($tier->fresh()->isPurchasedBy($buyer));
        $this->assertSame(0, (int) $listing->fresh()->sales_count);
        $this->actingAs($buyer)
            ->get(route('digital-products.download', $purchase))
            ->assertHeaderMissing('content-disposition');
    }
}
