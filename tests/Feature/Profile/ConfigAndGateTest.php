<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Services\AppConfigService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class ConfigAndGateTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        RateLimiter::clear('x');
    }

    public function test_config_is_public_and_has_the_expected_shape(): void
    {
        $r = $this->api('GET', '/config')->assertOk();
        $r->assertJsonStructure(['min_app_version' => ['default'], 'maintenance' => ['enabled', 'message'], 'quotas' => ['chat_per_month', 'files_per_month', 'free_profiles', 'upload_max_mb'],
            'flags' => ['phone_otp', 'apple_login', 'google_login', 'email_login'], 'announcement', 'server_time']);
        $r->assertJsonPath('quotas.chat_per_month', 30)->assertJsonPath('quotas.files_per_month', 5)->assertJsonPath('quotas.upload_max_mb', 10);
        $this->assertStringContainsString('max-age=60', $r->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('secret', strtolower($r->getContent()));
    }

    public function test_app_config_rows_override_defaults(): void
    {
        app(AppConfigService::class)->set('announcement', ['id' => 'a1', 'text' => 'Yangi shablonlar!']);
        app(AppConfigService::class)->set('quotas', ['chat_per_month' => 99]);
        $r = $this->api('GET', '/config')->assertOk();
        $r->assertJsonPath('announcement.text', 'Yangi shablonlar!')->assertJsonPath('quotas.chat_per_month', 99)->assertJsonPath('quotas.files_per_month', 5);
    }

    public function test_maintenance_mode_blocks_everything_but_config(): void
    {
        app(AppConfigService::class)->set('maintenance', ['enabled' => true, 'message' => 'Soat 03:00 gacha']);
        $this->api('GET', '/config')->assertOk()->assertJsonPath('maintenance.enabled', true);
        $this->api('POST', '/auth/google', ['id_token' => 'x'])->assertStatus(503)->assertJsonPath('code', 'maintenance')->assertJsonPath('message', 'Soat 03:00 gacha')->assertHeader('Retry-After');
        $this->api('GET', '/me', [], $this->bearer(User::factory()->create()))->assertStatus(503);
    }

    public function test_old_app_version_gets_426_but_config_stays_reachable(): void
    {
        app(AppConfigService::class)->set('min_app_version', ['default' => '1.2.0', 'ios' => '1.3.0']);
        $this->api('GET', '/config', [], ['X-App-Version' => '1.0.0'])->assertOk();
        $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'], ['X-App-Version' => '1.1.9'])->assertStatus(426)->assertJsonPath('code', 'upgrade_required')->assertJsonPath('min_version', '1.2.0');
        $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'], ['X-App-Version' => '1.2.0+45'])->assertStatus(401); // passes the gate
        $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'], ['X-App-Version' => '1.2.5', 'X-App-Platform' => 'ios'])->assertStatus(426)->assertJsonPath('min_version', '1.3.0');
        $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'], ['X-App-Version' => '1.2.5', 'X-App-Platform' => 'android'])->assertStatus(401);
        $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'], ['X-App-Version' => '10.0.0'])->assertStatus(401); // 10 > 1.2 numerically
    }

    public function test_missing_version_header_is_allowed(): void
    {
        app(AppConfigService::class)->set('min_app_version', ['default' => '9.0.0']);
        $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'])->assertStatus(401);
    }

    public function test_error_envelope_for_common_failures(): void
    {
        $this->api('POST', '/auth/refresh', [])->assertStatus(422)->assertJsonStructure(['code', 'message', 'field', 'errors'])->assertJsonPath('code', 'validation_failed');
        $this->api('GET', '/no-such-endpoint')->assertStatus(404)->assertJson(['code' => 'not_found', 'field' => null]);
        $this->api('PUT', '/config')->assertStatus(405)->assertJsonPath('code', 'method_not_allowed');
        $this->api('GET', '/me')->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
    }

    public function test_auth_endpoints_are_limited_to_10_per_minute_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'])->assertStatus(401);
        }
        $this->api('POST', '/auth/refresh', ['refresh_token' => 'x'])->assertStatus(429)->assertJsonPath('code', 'rate_limited')->assertHeader('Retry-After');
        // other, non-auth endpoints are unaffected
        $this->api('GET', '/config')->assertOk();
    }

    public function test_slug_check_is_limited_to_30_per_minute(): void
    {
        $h = $this->bearer(User::factory()->create());
        for ($i = 0; $i < 30; $i++) {
            $this->api('GET', '/slugs/check?slug=free-'.$i, [], $h)->assertOk();
        }
        $this->api('GET', '/slugs/check?slug=free-x', [], $h)->assertStatus(429)->assertJsonPath('code', 'rate_limited');
    }

    public function test_responses_of_private_endpoints_are_not_cacheable(): void
    {
        $h = $this->bearer(User::factory()->create());
        $this->assertStringContainsString('no-store', $this->api('GET', '/me', [], $h)->headers->get('Cache-Control'));
    }

    public function test_me_update_validates_and_does_not_allow_privileged_fields(): void
    {
        $u = User::factory()->create(['is_active' => true]);
        $h = $this->bearer($u);
        $this->api('PATCH', '/me', ['name' => 'Yangi Ism', 'locale' => 'ru', 'theme' => 'dark', 'email' => 'evil@example.test', 'is_active' => false, 'ai_tier' => 'enterprise'], $h)
            ->assertOk()->assertJsonPath('data.name', 'Yangi Ism')->assertJsonPath('data.locale', 'ru')->assertJsonPath('data.theme', 'dark');
        $u->refresh();
        $this->assertNotSame('evil@example.test', $u->email);
        $this->assertTrue((bool) $u->is_active);
        $this->assertSame('free', $u->ai_tier);
        $this->api('PATCH', '/me', ['locale' => 'xx'], $h)->assertStatus(422)->assertJsonPath('field', 'locale');
        $this->api('PATCH', '/me', ['name' => str_repeat('a', 121)], $h)->assertStatus(422);
    }

    public function test_expected_client_errors_are_not_sent_to_the_error_bot(): void
    {
        $handler = app(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $this->assertFalse($handler->shouldReport(\App\Domain\Profile\Support\ProfileApiException::make('invalid_code', 'x', 422)));
        $this->assertTrue($handler->shouldReport(new \RuntimeException('real bug')));
    }
}
