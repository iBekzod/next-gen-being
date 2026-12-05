<?php

namespace Tests\Feature\Content;

use App\Models\FunnelEvent;
use App\Models\OutboundClick;
use App\Services\Revenue\AffiliateStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FunnelReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_shows_funnel_and_top_link_without_referral_url(): void
    {
        OutboundClick::create(['slug' => 'elevenlabs', 'is_affiliate' => true, 'ip_hash' => 'a']);
        OutboundClick::create(['slug' => 'murf', 'is_affiliate' => false, 'ip_hash' => 'b']);
        OutboundClick::create(['slug' => 'murf', 'is_affiliate' => false, 'ip_hash' => 'c']);
        FunnelEvent::record(FunnelEvent::EMAIL_GATE, 'demo');
        FunnelEvent::record(FunnelEvent::CHECKOUT, '1');

        $stats = app(AffiliateStats::class);
        $summary = $stats->summary(7);

        $this->assertSame(3, $summary['funnel']['clicks']);
        $this->assertSame(1, $summary['funnel']['email_gate']);
        $this->assertSame(1, $summary['funnel']['checkouts']);
        $this->assertSame(0, $summary['funnel']['sales']);
        $this->assertSame('murf', $summary['top_unmonetized']['slug']);
        $this->assertStringContainsString('Sign up next: murf (2 clicks', $stats->format($summary));
    }

    public function test_empty_report_formats(): void
    {
        $stats = app(AffiliateStats::class);

        $this->assertStringContainsString('No clicks logged.', $stats->format($stats->summary(7)));
    }
}
