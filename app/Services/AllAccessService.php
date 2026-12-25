<?php

namespace App\Services;

use App\Models\DigitalProduct;
use App\Models\ProductPurchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The one-time "All access" pass (DigitalProduct tier `all_access`).
 *
 * What it covers: the paid design / bundle download of every published
 * first-party marketplace listing (listings sold by the same account that owns
 * the pass), including listings added after the purchase. It does NOT cover
 * third-party sellers, the free prompt tier (already free), or anything that
 * has no downloadable file yet.
 *
 * Mechanism: for each covered product the buyer gets an ordinary
 * ProductPurchase row (amount 0, no revenue, same Lemon Squeezy order id as the
 * pass). Reusing the order id means a full refund of the order revokes every
 * granted row through the existing order_refunded handler, and amount 0 keeps
 * MarketplaceListing::refreshStats() from counting them as sales.
 * sync() is idempotent and is re-run on the downloads pages, so products added
 * later appear without any webhook.
 */
class AllAccessService
{
    public function pass(): ?DigitalProduct
    {
        return DigitalProduct::query()
            ->where('tier', DigitalProduct::TIER_ALL_ACCESS)
            ->where('status', 'published')
            ->first();
    }

    /**
     * Products an all-access holder is entitled to: one per published
     * first-party listing, the bundle if it has a file, else the design.
     *
     * @return \Illuminate\Support\Collection<int, DigitalProduct>
     */
    public function coveredProducts(DigitalProduct $pass)
    {
        return DigitalProduct::query()
            ->whereIn('tier', [DigitalProduct::TIER_BUNDLE, DigitalProduct::TIER_DESIGN])
            ->where('status', 'published')
            ->where('is_free', false)
            ->where('price', '>', 0)
            ->whereNotNull('file_path')
            ->whereHas('listing', fn ($q) => $q->published()->where('seller_id', $pass->creator_id))
            ->get()
            ->groupBy('listing_id')
            ->map(fn ($tiers) => $tiers->sortBy(fn ($t) => $t->tier === DigitalProduct::TIER_BUNDLE ? 0 : 1)->first())
            ->values();
    }

    /**
     * Make sure the user holds a purchase row for every covered product.
     * Returns the number of rows created. No-op unless the user has a
     * completed pass purchase.
     */
    public function sync(User $user): int
    {
        $pass = $this->pass();
        if (! $pass) {
            return 0;
        }

        $created = 0;

        DB::transaction(function () use ($user, $pass, &$created) {
            // Serialise against concurrent syncs and refunds: re-read the pass row under lock.
            $order = ProductPurchase::query()
                ->where('user_id', $user->id)
                ->where('digital_product_id', $pass->id)
                ->where('status', 'completed')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return;
            }

            // Skip products the user already holds (completed), and rows refunded
            // under THIS order (a refund must not be undone by sync). A refunded row
            // from an older order does not block a fresh grant.
            $have = ProductPurchase::query()
                ->where('user_id', $user->id)
                ->where(fn ($q) => $q->where('status', 'completed')
                    ->orWhere('lemonsqueezy_order_id', $order->lemonsqueezy_order_id))
                ->pluck('digital_product_id')
                ->flip();

            foreach ($this->coveredProducts($pass) as $product) {
                if ($have->has($product->id)) {
                    continue;
                }

                ProductPurchase::create([
                    'user_id'                  => $user->id,
                    'digital_product_id'       => $product->id,
                    'amount'                   => 0,
                    'currency'                 => 'USD',
                    'status'                   => 'completed',
                    'lemonsqueezy_order_id'    => $order->lemonsqueezy_order_id,
                    'lemonsqueezy_receipt_url' => $order->lemonsqueezy_receipt_url,
                    'license_key'              => ProductPurchase::generateLicenseKey(),
                    'creator_revenue'          => 0,
                    'platform_revenue'         => 0,
                ]);
                $created++;
            }
        });

        return $created;
    }
}
