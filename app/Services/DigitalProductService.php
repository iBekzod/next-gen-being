<?php

namespace App\Services;

use App\Models\DigitalProduct;
use App\Models\ProductPurchase;
use Illuminate\Support\Str;

class DigitalProductService
{
    public function __construct(
        protected BloggerMonetizationService $monetization
    ) {}

    public function createProduct(array $data): DigitalProduct
    {
        $product = DigitalProduct::create([
            ...$data,
            'slug' => Str::slug($data['title']),
            'status' => $data['status'] ?? 'draft',
        ]);

        return $product;
    }

    public function processPurchase(array $webhookData): ProductPurchase
    {
        $customData = $webhookData['meta']['custom_data'] ?? [];
        $productId = $customData['product_id'] ?? null;
        $userId = $customData['user_id'] ?? null;

        if (!$productId || !$userId) {
            throw new \Exception('Missing product_id or user_id in webhook data');
        }

        $product = DigitalProduct::findOrFail($productId);

        // Calculate revenue split
        // The all-access pass is charged via the catch-all variant with a custom
        // price: refuse an order whose pre-tax, pre-discount subtotal is below the
        // pass price, so a mismatched checkout can never unlock the whole catalogue.
        if ($product->isAllAccess()) {
            $subtotal = (int) ($webhookData['data']['attributes']['subtotal'] ?? 0);
            $paid = (int) ($webhookData['data']['attributes']['total'] ?? 0);
            if ($subtotal < (int) round($product->price * 100) || $paid <= 0) {
                throw new \RuntimeException("All-access order subtotal {$subtotal} is below the pass price");
            }
        }

        $orderAmount = $webhookData['data']['attributes']['total'] / 100; // Convert from cents
        $creatorRevenue = $orderAmount * ($product->revenue_share_percentage / 100);
        $platformRevenue = $orderAmount - $creatorRevenue;

        $purchase = ProductPurchase::create([
            'user_id' => $userId,
            'digital_product_id' => $productId,
            'amount' => $orderAmount,
            'status' => 'completed',
            'lemonsqueezy_order_id' => $webhookData['data']['id'],
            'lemonsqueezy_receipt_url' => $webhookData['data']['attributes']['urls']['receipt'] ?? null,
            'license_key' => ProductPurchase::generateLicenseKey(),
            'creator_revenue' => $creatorRevenue,
            'platform_revenue' => $platformRevenue,
        ]);

        // Track creator earnings
        $this->monetization->recordDigitalProductSale(
            $product->creator,
            $product,
            $creatorRevenue
        );

        // Increment product stats
        $product->incrementPurchases();

        // Keep the marketplace listing's real sales_count in step.
        $product->listing?->refreshStats();

        // A failed grant must never undo or hide a successful payment: the pass
        // row is already saved, and sync() re-runs on the buyer's next visit.
        if ($product->isAllAccess()) {
            try {
                app(AllAccessService::class)->sync($purchase->user);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('All-access grant failed; will retry on next visit', [
                    'purchase_id' => $purchase->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $purchase;
    }
}
