<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use LemonSqueezy\Laravel\Events\WebhookHandled;

class HandleLemonSqueezyWebhook
{
    /**
     * Handle LemonSqueezy webhook events for AI subscriptions
     */
    public function handle(WebhookHandled $event): void
    {
        $payload = $event->payload;
        $eventName = $payload['meta']['event_name'] ?? null;

        Log::info('LemonSqueezy Webhook Received', [
            'event' => $eventName,
            'payload' => $payload,
        ]);

        match ($eventName) {
            'subscription_created' => $this->handleSubscriptionCreated($payload),
            'subscription_updated' => $this->handleSubscriptionUpdated($payload),
            'subscription_cancelled' => $this->handleSubscriptionCancelled($payload),
            'subscription_resumed' => $this->handleSubscriptionResumed($payload),
            'subscription_expired' => $this->handleSubscriptionExpired($payload),
            'subscription_paused' => $this->handleSubscriptionPaused($payload),
            'subscription_unpaused' => $this->handleSubscriptionUnpaused($payload),
            'order_created' => $this->handleOrderCreated($payload),
            'order_refunded' => $this->handleOrderRefunded($payload),
            default => null,
        };
    }

    /**
     * Revoke access when a one-time order is fully refunded. Lemon Squeezy also
     * sends order_refunded for partial refunds (refunded=false): those keep access.
     */
    protected function handleOrderRefunded(array $payload): void
    {
        $orderId = $payload['data']['id'] ?? null;

        if (!$orderId || empty($payload['data']['attributes']['refunded'])) {
            return;
        }

        $purchases = \App\Models\ProductPurchase::with('product')
            ->where('lemonsqueezy_order_id', $orderId)
            ->where('status', 'completed')
            ->get();

        foreach ($purchases as $purchase) {
            $purchase->update(['status' => 'refunded']);
            $purchase->product?->listing?->refreshStats();

            Log::info('Digital product purchase refunded', [
                'purchase_id' => $purchase->id,
                'order_id' => $orderId,
            ]);
        }
    }

    /**
     * Handle a completed one-time order — used for digital-product purchases.
     * Only orders that carry our product_id/user_id custom data are ours;
     * subscription first-payments also emit order_created but are handled via
     * the subscription_* events, so we ignore those here.
     */
    protected function handleOrderCreated(array $payload): void
    {
        $customData = $payload['meta']['custom_data'] ?? [];

        if (empty($customData['product_id']) || empty($customData['user_id'])) {
            return;
        }

        // Idempotency: Lemon Squeezy may retry webhooks. Never create the
        // purchase (or pay the creator) twice for the same order.
        $orderId = $payload['data']['id'] ?? null;
        if ($orderId && \App\Models\ProductPurchase::where('lemonsqueezy_order_id', $orderId)->exists()) {
            Log::info('Digital product order already processed', ['order_id' => $orderId]);
            return;
        }

        try {
            $purchase = app(\App\Services\DigitalProductService::class)->processPurchase($payload);

            Log::info('Digital product purchase completed', [
                'purchase_id' => $purchase->id,
                'product_id' => $customData['product_id'],
                'user_id' => $customData['user_id'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Digital product purchase processing failed', [
                'error' => $e->getMessage(),
                'custom_data' => $customData,
            ]);
        }
    }

    /**
     * Handle subscription created event
     */
    protected function handleSubscriptionCreated(array $payload): void
    {
        $data = $payload['data'] ?? [];
        $attributes = $data['attributes'] ?? [];
        $customerId = $attributes['customer_id'] ?? null;
        $variantId = $attributes['variant_id'] ?? null;

        // Find user by LemonSqueezy customer ID
        $user = User::where('lemon_squeezy_customer_id', $customerId)->first();

        // First-time subscribers aren't linked to a customer yet — fall back to
        // the user_id we passed in checkout custom data, and link the customer
        // so later subscription_* events resolve by customer_id.
        if (!$user) {
            $customUserId = $payload['meta']['custom_data']['user_id'] ?? null;
            if ($customUserId) {
                $user = User::find($customUserId);
                if ($user && $customerId && !$user->lemon_squeezy_customer_id) {
                    $user->update(['lemon_squeezy_customer_id' => $customerId]);
                }
            }
        }

        if (!$user) {
            Log::warning('User not found for LemonSqueezy customer', ['customer_id' => $customerId]);
            return;
        }

        // Map variant ID to AI tier
        $tier = $this->mapVariantToAITier($variantId);

        if ($tier) {
            $user->upgradeAITier($tier);

            Log::info('AI subscription created', [
                'user_id' => $user->id,
                'tier' => $tier,
                'variant_id' => $variantId,
            ]);
        }
    }

    /**
     * Handle subscription updated event
     */
    protected function handleSubscriptionUpdated(array $payload): void
    {
        $data = $payload['data'] ?? [];
        $attributes = $data['attributes'] ?? [];
        $customerId = $attributes['customer_id'] ?? null;
        $variantId = $attributes['variant_id'] ?? null;
        $status = $attributes['status'] ?? null;

        $user = User::where('lemon_squeezy_customer_id', $customerId)->first();

        if (!$user) {
            Log::warning('User not found for LemonSqueezy customer', ['customer_id' => $customerId]);
            return;
        }

        // If variant changed (plan upgrade/downgrade)
        $newTier = $this->mapVariantToAITier($variantId);

        if ($newTier && $newTier !== $user->ai_tier) {
            $user->upgradeAITier($newTier);

            Log::info('AI subscription tier updated', [
                'user_id' => $user->id,
                'old_tier' => $user->ai_tier,
                'new_tier' => $newTier,
            ]);
        }

        // If subscription status changed
        if ($status === 'cancelled' || $status === 'expired') {
            $this->downgradeUserToFree($user);
        }
    }

    /**
     * Handle subscription cancelled event
     */
    protected function handleSubscriptionCancelled(array $payload): void
    {
        $data = $payload['data'] ?? [];
        $attributes = $data['attributes'] ?? [];
        $customerId = $attributes['customer_id'] ?? null;
        $endsAt = $attributes['ends_at'] ?? null;

        $user = User::where('lemon_squeezy_customer_id', $customerId)->first();

        if (!$user) {
            return;
        }

        // Update expiration date but don't downgrade immediately
        // Allow access until end of billing period
        if ($endsAt) {
            $user->update([
                'ai_tier_expires_at' => $endsAt,
            ]);

            Log::info('AI subscription cancelled', [
                'user_id' => $user->id,
                'expires_at' => $endsAt,
            ]);
        }
    }

    /**
     * Handle subscription resumed event
     */
    protected function handleSubscriptionResumed(array $payload): void
    {
        $data = $payload['data'] ?? [];
        $attributes = $data['attributes'] ?? [];
        $customerId = $attributes['customer_id'] ?? null;
        $variantId = $attributes['variant_id'] ?? null;

        $user = User::where('lemon_squeezy_customer_id', $customerId)->first();

        if (!$user) {
            return;
        }

        $tier = $this->mapVariantToAITier($variantId);

        if ($tier) {
            $user->upgradeAITier($tier);

            Log::info('AI subscription resumed', [
                'user_id' => $user->id,
                'tier' => $tier,
            ]);
        }
    }

    /**
     * Handle subscription expired event
     */
    protected function handleSubscriptionExpired(array $payload): void
    {
        $data = $payload['data'] ?? [];
        $attributes = $data['attributes'] ?? [];
        $customerId = $attributes['customer_id'] ?? null;

        $user = User::where('lemon_squeezy_customer_id', $customerId)->first();

        if (!$user) {
            return;
        }

        $this->downgradeUserToFree($user);

        Log::info('AI subscription expired', [
            'user_id' => $user->id,
        ]);
    }

    /**
     * Handle subscription paused event
     */
    protected function handleSubscriptionPaused(array $payload): void
    {
        $data = $payload['data'] ?? [];
        $attributes = $data['attributes'] ?? [];
        $customerId = $attributes['customer_id'] ?? null;

        $user = User::where('lemon_squeezy_customer_id', $customerId)->first();

        if (!$user) {
            return;
        }

        // Optionally pause AI access
        Log::info('AI subscription paused', [
            'user_id' => $user->id,
        ]);
    }

    /**
     * Handle subscription unpaused event
     */
    protected function handleSubscriptionUnpaused(array $payload): void
    {
        $data = $payload['data'] ?? [];
        $attributes = $data['attributes'] ?? [];
        $customerId = $attributes['customer_id'] ?? null;
        $variantId = $attributes['variant_id'] ?? null;

        $user = User::where('lemon_squeezy_customer_id', $customerId)->first();

        if (!$user) {
            return;
        }

        $tier = $this->mapVariantToAITier($variantId);

        if ($tier) {
            $user->upgradeAITier($tier);

            Log::info('AI subscription unpaused', [
                'user_id' => $user->id,
                'tier' => $tier,
            ]);
        }
    }

    /**
     * Map LemonSqueezy variant ID to AI tier
     */
    protected function mapVariantToAITier(?string $variantId): ?string
    {
        if (!$variantId) {
            return null;
        }

        // Map variant IDs to AI tiers (update these with your actual variant IDs from LemonSqueezy)
        $variantTiers = [
            config('services.lemonsqueezy.ai_basic_variant_id') => 'basic',
            config('services.lemonsqueezy.ai_premium_variant_id') => 'premium',
            config('services.lemonsqueezy.ai_enterprise_variant_id') => 'enterprise',
        ];

        return $variantTiers[$variantId] ?? null;
    }

    /**
     * Downgrade user to free tier
     */
    protected function downgradeUserToFree(User $user): void
    {
        $user->downgradeAITier();

        Log::info('User downgraded to free AI tier', [
            'user_id' => $user->id,
        ]);
    }
}
