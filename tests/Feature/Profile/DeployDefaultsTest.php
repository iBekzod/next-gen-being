<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Services\AppConfigService;
use App\Domain\Profile\Services\OidcVerifier;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

/** Production defaults agreed in the design review (domain, social login flags, fail-closed provider). */
class DeployDefaultsTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    public function test_default_profile_domain_is_portfolio_and_does_not_clash_with_the_legacy_profile_host(): void
    {
        $saved = [getenv('PROFILE_DOMAIN'), $_ENV['PROFILE_DOMAIN'] ?? null, $_SERVER['PROFILE_DOMAIN'] ?? null];
        putenv('PROFILE_DOMAIN');
        unset($_ENV['PROFILE_DOMAIN'], $_SERVER['PROFILE_DOMAIN']);
        try {
            $cfg = require base_path('config/profile.php');
        } finally {
            if ($saved[0] !== false) {
                putenv('PROFILE_DOMAIN='.$saved[0]);
            }
            $_ENV['PROFILE_DOMAIN'] = $saved[1];
            $_SERVER['PROFILE_DOMAIN'] = $saved[2];
        }
        $this->assertSame('portfolio.nextgenbeing.com', $cfg['domain']);
        // the only host-bound route outside the profile module is the legacy owner page on profile.nextgenbeing.com
        $hosts = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->reject(fn ($r) => str_contains($r->getActionName(), 'Domain\\Profile'))
            ->map(fn ($r) => $r->getDomain())->filter()->unique()->values()->all();
        $this->assertNotContains('portfolio.nextgenbeing.com', $hosts);
    }

    public function test_social_logins_are_off_without_client_ids_and_config_never_500s(): void
    {
        $this->setUpProfile();
        config(['profile.auth.google.client_ids' => [], 'profile.auth.apple.client_ids' => []]);
        app(AppConfigService::class)->flush();
        $r = $this->api('GET', '/config')->assertOk();
        $r->assertJsonPath('flags.google_login', false)->assertJsonPath('flags.apple_login', false)->assertJsonPath('flags.email_login', true);

        Http::fake(); // no JWKS download must happen for an unconfigured provider
        $this->api('POST', '/auth/google', ['id_token' => 'x.y.z', 'nonce' => 'n', 'device' => ['platform' => 'ios']])->assertStatus(503)->assertJsonPath('code', 'provider_not_configured');
        $this->api('POST', '/auth/apple', ['id_token' => 'x.y.z', 'nonce' => 'n'])->assertStatus(503)->assertJsonPath('code', 'provider_not_configured');
        Http::assertNothingSent();
    }

    public function test_social_logins_turn_on_with_client_ids_and_an_admin_row_can_switch_them_off(): void
    {
        $this->setUpProfile(); // sets google + apple client ids
        app(AppConfigService::class)->flush();
        $this->api('GET', '/config')->assertJsonPath('flags.google_login', true)->assertJsonPath('flags.apple_login', true);
        app(AppConfigService::class)->set('flags', ['google_login' => false]);
        $this->api('GET', '/config')->assertJsonPath('flags.google_login', false)->assertJsonPath('flags.apple_login', true);
    }
}
