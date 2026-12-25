<?php

namespace App\Http\Controllers;

use App\Models\DigitalProduct;
use App\Models\ProductPurchase;
use App\Services\AllAccessService;
use App\Services\DigitalProductService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DigitalProductController extends Controller
{
    public function __construct(
        protected DigitalProductService $productService,
        protected AllAccessService $allAccess
    ) {}

    /**
     * Display a listing of digital products
     */
    public function index(Request $request)
    {
        $query = DigitalProduct::published()
            // The all-access pass is sold on /market only.
            ->where(fn ($q) => $q->whereNull('tier')->orWhere('tier', '!=', DigitalProduct::TIER_ALL_ACCESS));

        // Filter by type
        if ($request->filled('type')) {
            $query->type($request->type);
        }

        // Filter by category
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        // Sort
        if ($request->filled('sort')) {
            match($request->sort) {
                'popular' => $query->popular(),
                'price-low' => $query->orderBy('price'),
                'price-high' => $query->orderByDesc('price'),
                'newest' => $query->orderByDesc('published_at'),
                default => $query->orderByDesc('published_at'),
            };
        } else {
            $query->orderByDesc('published_at');
        }

        $products = $query->paginate(12);

        // Get available categories
        $categories = DigitalProduct::published()
            ->distinct('category')
            ->pluck('category')
            ->filter()
            ->values();

        return view('digital-products.index', compact('products', 'categories'));
    }

    /**
     * Display the specified digital product
     */
    public function show(DigitalProduct $product)
    {
        if ($product->status !== 'published') {
            abort(404);
        }

        // The all-access pass has no product page of its own; it lives on /market.
        if ($product->isAllAccess()) {
            return redirect()->to(route('marketplace.index').'#all-access');
        }

        $isPurchased = auth()->check() && $product->isPurchasedBy(auth()->user());

        $relatedProducts = DigitalProduct::published()
            ->where('type', $product->type)
            ->where('id', '!=', $product->id)
            ->limit(4)
            ->get();

        return view('digital-products.show', compact('product', 'isPurchased', 'relatedProducts'));
    }

    /**
     * Initiate purchase of a digital product
     */
    public function purchase(DigitalProduct $product)
    {
        // A marketplace `prompt` tier is an email magnet, NOT a sale. It is
        // reachable from /resources too (DigitalProduct::published() filters on
        // status only), and since the tier became `is_free` the free branch
        // below would mint a ProductPurchase for it — corrupting sales_count and
        // breaking the rule that a free prompt never produces a purchase row.
        // Send the visitor to the marketplace listing, where the email gate lives.
        if ($product->listing_id && $product->tier === 'prompt') {
            return $product->listing
                ? redirect()->route('marketplace.show', $product->listing)
                : back()->with('info', 'This prompt is available from its marketplace page.');
        }

        if ($product->status !== 'published') {
            return back()->with('error', 'Product is no longer available');
        }

        if (!auth()->check()) {
            return redirect()->route('login')->with('redirect', route('digital-products.show', $product));
        }

        // Pass holders may own this product via All Access before they opened
        // their downloads page; grant first so they are never charged twice.
        $this->allAccess->sync(auth()->user());

        // Check if already purchased
        if ($product->isPurchasedBy(auth()->user())) {
            return redirect()->route('digital-products.download-index')
                ->with('info', 'You already own this product');
        }

        // A marketplace tier with no deliverable yet isn't for sale (e.g. the
        // full-code / bundle tiers before their files are uploaded).
        // (The all-access pass has no file of its own: it grants the real products.)
        if ($product->listing_id && empty($product->file_path)) {
            return back()->with('info', 'This option isn\'t available yet — check back soon.');
        }

        if ($product->is_free) {
            // Free product - instant access
            $purchase = ProductPurchase::create([
                'user_id' => auth()->id(),
                'digital_product_id' => $product->id,
                'amount' => 0,
                'currency' => 'USD',
                'status' => 'completed',
                'license_key' => ProductPurchase::generateLicenseKey(),
                'creator_revenue' => 0,
                'platform_revenue' => 0,
            ]);

            $product->incrementPurchases();

            return redirect()->route('digital-products.download-index')
                ->with('success', 'Product downloaded successfully!');
        }

        // Paid product → hosted Lemon Squeezy checkout.
        // Resolve which variant to charge against:
        //  - a product with its own variant uses it (existing digital products);
        //  - a marketplace tier without one falls back to a single "catch-all"
        //    variant, with the real price supplied per-checkout via `custom_price`.
        //    That means new marketplace tiers need zero Lemon Squeezy setup.
        $variantId = $product->lemonsqueezy_variant_id;
        $customPrice = null;

        if (empty($variantId) && ($product->listing_id || $product->isAllAccess())) {
            $variantId = config('services.lemonsqueezy.marketplace_variant_id');
            $customPrice = (int) round($product->price * 100); // cents
        }

        if (empty($variantId)) {
            return back()->with('error', 'This product isn\'t available for purchase yet. Please check back soon.');
        }

        $user = auth()->user();

        $checkoutData = [
            'variant_id' => $variantId,
            'checkout_data' => [
                'email' => $user->email,
                'name' => $user->name,
                // Echoed back on the `order_created` webhook as meta.custom_data,
                // letting us match the payment to the buyer + product.
                'custom' => [
                    'product_id' => (string) $product->id,
                    'user_id' => (string) $user->id,
                    // Required by the Lemon Squeezy package: without these its
                    // webhook controller answers 400 and no purchase is recorded.
                    'billable_id' => (string) $user->getKey(),
                    'billable_type' => $user->getMorphClass(),
                ],
            ],
            'product_options' => [
                // Show the tier's own name on the catch-all checkout/receipt.
                'name' => $product->title,
                'redirect_url' => route('digital-products.download-index'),
                'receipt_button_text' => 'Access your download',
                'receipt_thank_you_note' => 'Thank you! Your purchase is ready in your downloads.',
            ],
            'preview' => false,
        ];

        if ($customPrice !== null) {
            $checkoutData['custom_price'] = $customPrice;
        }

        $checkoutUrl = app(\App\Services\LemonSqueezyService::class)->createCheckout($checkoutData);

        if ($checkoutUrl) {
            \App\Models\FunnelEvent::record(\App\Models\FunnelEvent::CHECKOUT, (string) $product->id);

            return redirect()->away($checkoutUrl);
        }

        return back()->with('error', 'We couldn\'t start checkout just now. Please try again in a moment.');
    }

    /**
     * Download a purchased product
     */
    public function download(ProductPurchase $purchase)
    {
        // Check authorization
        if ($purchase->user_id !== auth()->id()) {
            abort(403, 'Unauthorized');
        }

        // Check if download is allowed
        if (!$purchase->canDownload()) {
            if ($purchase->download_count >= $purchase->download_limit) {
                return back()->with('error', 'Download limit exceeded (max 10 downloads)');
            }

            if ($purchase->expires_at && $purchase->expires_at->isPast()) {
                return back()->with('error', 'Download access has expired');
            }

            return back()->with('error', 'Cannot download this product');
        }

        // Return file download
        $filePath = $purchase->product->file_path;

        if (empty($filePath) || ! Storage::disk('private')->exists($filePath)) {
            return back()->with('error', 'This download isn\'t ready yet. Please contact support.');
        }

        // Increment download count
        $purchase->incrementDownload();
        $purchase->product->incrementDownloads();

        // Preserve the real file extension (e.g. .html, .md) in the download name.
        $ext = pathinfo($filePath, PATHINFO_EXTENSION) ?: 'txt';

        return Storage::disk('private')->download($filePath, $purchase->product->slug . '.' . $ext);
    }

    /**
     * Display user's purchased products
     */
    public function myPurchases()
    {
        $this->middleware('auth');

        $this->allAccess->sync(auth()->user());

        $purchases = auth()->user()
            ->purchases()
            ->with('product')
            ->latest()
            ->paginate(10);

        return view('digital-products.my-purchases', compact('purchases'));
    }

    /**
     * List all purchases for download index
     */
    public function downloadIndex()
    {
        $this->middleware('auth');

        $this->allAccess->sync(auth()->user());

        $purchases = auth()->user()
            ->purchases()
            ->where('status', 'completed')
            ->with('product')
            ->latest()
            ->paginate(12);

        return view('digital-products.download-index', compact('purchases'));
    }
}
