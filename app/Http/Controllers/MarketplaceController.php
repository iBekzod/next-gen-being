<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceListing;
use App\Services\AllAccessService;
use App\Services\DemoStorageService;
use Illuminate\Http\Request;

class MarketplaceController extends Controller
{
    public function index(Request $request, AllAccessService $allAccess)
    {
        $query = MarketplaceListing::published()->withCount('tiers')->with('tiers');

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        if ($q = trim((string) $request->query('q'))) {
            $like = '%'.mb_strtolower(addcslashes($q, '%_\\')).'%';
            $query->where(fn ($w) => $w->whereRaw('lower(title) like ?', [$like])
                ->orWhereRaw('lower(tagline) like ?', [$like]));
        }

        $sort = $request->query('sort', 'newest');
        match ($sort) {
            'popular' => $query->orderByDesc('sales_count'),
            default   => $query->orderByDesc('published_at'),
        };

        $listings = $query->paginate(24)->withQueryString();

        $categories = MarketplaceListing::published()
            ->whereNotNull('category')->distinct()->pluck('category');

        // "All access" pass: shown on the unfiltered first page only.
        $pass = $passCount = null;
        $ownsPass = false;
        if (! $request->filled('category') && ! $request->filled('q') && $listings->currentPage() === 1) {
            $pass = $allAccess->pass();
            if ($pass) {
                $passCount = $allAccess->coveredProducts($pass)->count();
                $ownsPass = $pass->isPurchasedBy($request->user());
            }
        }

        return view('marketplace.index', compact('listings', 'categories', 'pass', 'passCount', 'ownsPass'));
    }

    public function show(MarketplaceListing $listing, DemoStorageService $demos)
    {
        abort_unless($listing->status === 'published', 404);

        $listing->load(['tiers', 'seller']);

        $demoUrl = null;
        if ($listing->demo_type === 'static' && $demos->exists($listing->slug)) {
            $demoUrl = $demos->url($listing->slug);
        } elseif ($listing->demo_type === 'external') {
            $demoUrl = $listing->demo_url;
        }

        $related = MarketplaceListing::published()
            ->where('id', '!=', $listing->id)
            ->where('category', $listing->category)
            ->with('tiers')->take(4)->get();

        return view('marketplace.show', compact('listing', 'demoUrl', 'related'));
    }
}
