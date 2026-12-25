<?php

namespace App\Services\Revenue;

use App\Models\ContentView;
use App\Models\FunnelEvent;
use App\Models\OutboundClick;
use App\Models\Post;
use App\Models\ProductPurchase;
use Illuminate\Support\Facades\DB;

/**
 * Weekly funnel: post views, /go/<slug> clicks (outbound_clicks), prompt email
 * gate, market checkout and paid sales. Partner conversions are NOT known here:
 * the networks report sales in their own dashboards and no API key is
 * configured, so the report says "clicks only" instead of inventing a number.
 * The stages are counted independently; they are not one visitor's path.
 */
class AffiliateStats
{
    public function summary(int $days = 7, int $topPosts = 5): array
    {
        $since = now()->subDays($days);
        $prev = now()->subDays($days * 2);

        $perSlug = OutboundClick::query()
            ->where('created_at', '>=', $since)
            ->select('slug', 'is_affiliate', DB::raw('count(*) as clicks'), DB::raw('count(distinct ip_hash) as visitors'))
            ->groupBy('slug', 'is_affiliate')
            ->orderByDesc('clicks')
            ->get()
            ->map(fn ($r) => [
                'slug' => $r->slug,
                'earning' => (bool) $r->is_affiliate,
                'clicks' => (int) $r->clicks,
                'visitors' => (int) $r->visitors,
            ])->all();

        $prevTotal = OutboundClick::where('created_at', '>=', $prev)->where('created_at', '<', $since)->count();
        $total = OutboundClick::where('created_at', '>=', $since)->count();

        $top = OutboundClick::query()
            ->where('created_at', '>=', $since)
            ->whereNotNull('post_id')
            ->select('post_id', DB::raw('count(*) as clicks'))
            ->groupBy('post_id')
            ->orderByDesc('clicks')
            ->limit($topPosts)
            ->get();

        $pairs = OutboundClick::query()
            ->where('created_at', '>=', $since)
            ->whereNotNull('post_id')
            ->select('slug', 'post_id', 'is_affiliate', DB::raw('count(*) as clicks'))
            ->groupBy('slug', 'post_id', 'is_affiliate')
            ->orderByDesc('clicks')
            ->orderBy('slug')
            ->limit(10)
            ->get();

        $titles = Post::whereIn('id', $top->pluck('post_id')->merge($pairs->pluck('post_id'))->unique())
            ->pluck('title', 'id');

        $sales = ProductPurchase::query()
            ->where('created_at', '>=', $since)
            ->where('status', 'completed')
            ->where('amount', '>', 0)
            ->select('currency', DB::raw('count(*) as sales'), DB::raw('sum(amount) as revenue'))
            ->groupBy('currency')
            ->get();

        return [
            'days' => $days,
            'total_clicks' => $total,
            'previous_period_clicks' => $prevTotal,
            'earning_clicks' => (int) collect($perSlug)->where('earning', true)->sum('clicks'),
            'per_slug' => $perSlug,
            'top_posts' => $top->map(fn ($r) => [
                'post_id' => (int) $r->post_id,
                'title' => (string) ($titles[$r->post_id] ?? '?'),
                'clicks' => (int) $r->clicks,
            ])->all(),
            'per_slug_post' => $pairs->map(fn ($r) => [
                'slug' => $r->slug,
                'post_id' => (int) $r->post_id,
                'title' => (string) ($titles[$r->post_id] ?? '?'),
                'earning' => (bool) $r->is_affiliate,
                'clicks' => (int) $r->clicks,
            ])->all(),
            'top_unmonetized' => collect($perSlug)->firstWhere('earning', false),
            'funnel' => [
                'views' => ContentView::where('viewed_at', '>=', $since)->count(),
                'clicks' => $total,
                'email_gate' => FunnelEvent::where('type', FunnelEvent::EMAIL_GATE)->where('created_at', '>=', $since)->count(),
                'checkouts' => FunnelEvent::where('type', FunnelEvent::CHECKOUT)->where('created_at', '>=', $since)->count(),
                'sales' => (int) $sales->sum('sales'),
                'revenue' => $sales->mapWithKeys(fn ($r) => [(string) $r->currency => round((float) $r->revenue, 2)])->all(),
            ],
            'conversions' => null,
            'conversions_note' => 'Not available: networks report sales in their own dashboards (no API key configured). Clicks only.',
        ];
    }

    /** Plain-text version for the owner DM / artisan output. */
    public function format(array $s): string
    {
        $delta = $s['total_clicks'] - $s['previous_period_clicks'];
        $f = $s['funnel'];
        $revenue = collect($f['revenue'])->map(fn ($sum, $cur) => number_format($sum, 2) . ' ' . $cur)->implode(', ');

        $lines = [
            sprintf(
                'Funnel, last %d days: %d post views, %d /go/ clicks, %d email gate requests, %d market checkouts, %d paid sales%s.',
                $s['days'], $f['views'], $f['clicks'], $f['email_gate'], $f['checkouts'], $f['sales'],
                $revenue === '' ? '' : " ({$revenue})"
            ),
            sprintf(
                'Affiliate clicks, last %d days: %d (%s%d vs previous period). Earning-program clicks: %d.',
                $s['days'], $s['total_clicks'], $delta >= 0 ? '+' : '', $delta, $s['earning_clicks']
            ),
        ];
        if ($s['top_unmonetized']) {
            $lines[] = sprintf(
                'Sign up next: %s (%d clicks, no referral URL).',
                $s['top_unmonetized']['slug'], $s['top_unmonetized']['clicks']
            );
        }
        if ($s['per_slug'] === []) {
            $lines[] = 'No clicks logged.';
        }
        foreach ($s['per_slug'] as $r) {
            $lines[] = sprintf('  %s: %d clicks, %d visitors%s', $r['slug'], $r['clicks'], $r['visitors'], $r['earning'] ? '' : ' (no referral URL yet, earns nothing)');
        }
        if ($s['top_posts']) {
            $lines[] = 'Top posts by clicks:';
            foreach ($s['top_posts'] as $p) {
                $lines[] = sprintf('  #%d %s: %d', $p['post_id'], mb_substr($p['title'], 0, 70), $p['clicks']);
            }
        }
        if ($s['per_slug_post']) {
            $lines[] = 'Top link + post pairs:';
            foreach ($s['per_slug_post'] as $r) {
                $lines[] = sprintf('  %s on #%d: %d (%s)', $r['slug'], $r['post_id'], $r['clicks'], $r['earning'] ? 'affiliate' : 'not affiliate');
            }
        }
        $lines[] = 'Partner conversions: not tracked here (clicks only; check the PartnerStack dashboard).';

        return implode("\n", $lines);
    }
}
