<?php

namespace Tests\Unit\Http;

use App\Http\Middleware\CloudflareRealIp;
use Illuminate\Http\Request;
use Tests\TestCase;

class CloudflareRealIpTest extends TestCase
{
    private function ipFor(string $peer, ?string $cf): string
    {
        $r = Request::create('/x', 'GET', [], [], [], ['REMOTE_ADDR' => $peer] + ($cf !== null ? ['HTTP_CF_CONNECTING_IP' => $cf] : []));
        $seen = null;
        (new CloudflareRealIp)->handle($r, function ($req) use (&$seen) {
            $seen = $req->ip();

            return response('');
        });

        return $seen;
    }

    public function test_client_ip_is_taken_from_cf_header_when_the_peer_is_cloudflare(): void
    {
        $this->assertSame('203.0.113.7', $this->ipFor('173.245.48.9', '203.0.113.7'));
        $this->assertSame('203.0.113.7', $this->ipFor('104.16.1.1', '203.0.113.7'));
        $this->assertSame('2001:db8::5', $this->ipFor('2606:4700::1', '2001:db8::5'));
    }

    public function test_header_from_a_non_cloudflare_peer_cannot_spoof_the_ip(): void
    {
        $this->assertSame('198.51.100.9', $this->ipFor('198.51.100.9', '203.0.113.7'));
        $this->assertSame('127.0.0.1', $this->ipFor('127.0.0.1', '1.2.3.4'));
    }

    public function test_garbage_or_missing_header_is_ignored(): void
    {
        $this->assertSame('173.245.48.9', $this->ipFor('173.245.48.9', 'not-an-ip'));
        $this->assertSame('173.245.48.9', $this->ipFor('173.245.48.9', null));
    }

    public function test_it_is_global_so_rate_limit_keys_differ_per_real_client(): void
    {
        $this->assertContains(CloudflareRealIp::class, app(\Illuminate\Contracts\Http\Kernel::class)->getGlobalMiddleware());
        $key = fn (string $cf) => \Illuminate\Support\Facades\RateLimiter::limiter('profile-auth')(
            tap(Request::create('/x', 'POST', [], [], [], ['REMOTE_ADDR' => '172.64.0.1', 'HTTP_CF_CONNECTING_IP' => $cf]), fn ($r) => app(CloudflareRealIp::class)->handle($r, fn () => response('')))
        )->key;
        $this->assertNotSame($key('203.0.113.1'), $key('203.0.113.2'));
    }
}
