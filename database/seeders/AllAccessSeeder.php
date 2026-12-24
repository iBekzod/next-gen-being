<?php

namespace Database\Seeders;

use App\Models\DigitalProduct;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The one-time "All access" pass for /market (task #733). Idempotent.
 *
 * It is a normal paid DigitalProduct with no listing and no file: checkout goes
 * through the Lemon Squeezy catch-all variant with custom_price (no new Lemon
 * Squeezy product needed), and App\Services\AllAccessService turns the paid
 * order into download rows for the real products.
 */
class AllAccessSeeder extends Seeder
{
    /** USD. Launch price; the owner-approved range is $29-39. */
    public const PRICE = 29;

    public function run(): void
    {
        $seller = User::query()->orderBy('id')->first();
        if (! $seller) {
            return; // needs a user; UserSeeder runs first
        }

        $summary = 'One payment, no subscription: the paid download of every NextGenBeing marketplace product, '
            .'including the ones we add later.';

        $description = $summary."\n\n"
            ."What you get: for every published NextGenBeing marketplace product, its paid download. That is the bundle ZIP where a bundle exists, otherwise the full design file. "
            ."Products we publish on /market later are added to your downloads automatically, at no extra cost.\n\n"
            ."What \"lifetime\" means here: access to this set of products, for as long as the NextGenBeing marketplace is online. It is not a promise of any specific future release.\n\n"
            ."Not included: the free prompt plans (they are already free), products from third-party sellers, and anything that is not yet a published download. "
            ."Each file can be downloaded up to 10 times. A full refund of the order removes access.";

        DigitalProduct::updateOrCreate(
            ['slug' => DigitalProduct::ALL_ACCESS_SLUG],
            [
                'creator_id'               => $seller->id,
                'listing_id'               => null,
                'tier'                     => DigitalProduct::TIER_ALL_ACCESS,
                'title'                    => 'NextGenBeing All Access',
                'short_description'        => $summary,
                'description'              => $description,
                'type'                     => 'template',
                'price'                    => self::PRICE,
                'is_free'                  => false,
                'status'                   => 'published',
                'published_at'             => now(),
                'revenue_share_percentage' => DigitalProduct::MARKETPLACE_REVENUE_SHARE,
                'file_path'                => null,
                // No lemonsqueezy_variant_id: uses the marketplace catch-all variant + custom_price.
            ]
        );
    }
}
