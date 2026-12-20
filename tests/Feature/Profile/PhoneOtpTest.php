<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Services\PhoneOtpSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class PhoneOtpTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    public function test_phone_otp_is_off_by_default(): void
    {
        $this->assertFalse(config('profile.auth.phone_otp.enabled'));
        $this->api('POST', '/auth/phone/request', ['phone' => '+998901234567'])->assertStatus(404)->assertJsonPath('code', 'feature_disabled');
        $this->api('POST', '/auth/phone/verify', ['phone' => '+998901234567', 'code' => '123456'])->assertStatus(404)->assertJsonPath('code', 'feature_disabled');
        $this->api('GET', '/config')->assertJsonPath('flags.phone_otp', false);
    }

    private function fakeSender(): object
    {
        $sender = new class implements PhoneOtpSender {
            public array $sent = [];

            public function send(string $e164, string $code, string $lang): void
            {
                $this->sent[] = [$e164, $code];
            }
        };
        $this->app->instance(PhoneOtpSender::class, $sender);
        config(['profile.auth.phone_otp.enabled' => true]);

        return $sender;
    }

    public function test_enabled_flow_with_a_provider_works_and_stores_no_raw_phone(): void
    {
        $s = $this->fakeSender();
        $this->api('POST', '/auth/phone/request', ['phone' => '+998 90 123-45-67'])->assertStatus(202);
        [$phone, $code] = $s->sent[0];
        $this->assertSame('+998901234567', $phone);

        $r = $this->api('POST', '/auth/phone/verify', ['phone' => '+998901234567', 'code' => $code])->assertStatus(201);
        $this->assertNull($r->json('user.email')); // placeholder address is never exposed
        $this->assertDatabaseMissing('user_identities', ['subject' => '+998901234567']);
        $this->assertStringNotContainsString('998901234567', json_encode(\DB::table('user_identities')->get()));
        $this->assertStringNotContainsString('998901234567', json_encode(\DB::table('otp_challenges')->get()));
    }

    public function test_per_number_limit_is_5_per_day_and_3_failures_block(): void
    {
        $s = $this->fakeSender();
        for ($i = 0; $i < 5; $i++) {
            $this->api('POST', '/auth/phone/request', ['phone' => '+998901112233'])->assertStatus(202);
            $this->travel(61)->seconds();
        }
        $this->api('POST', '/auth/phone/request', ['phone' => '+998901112233'])->assertStatus(429)->assertJsonPath('code', 'otp_daily_limit');
        // a different number is unaffected
        $this->api('POST', '/auth/phone/request', ['phone' => '+998907778899'])->assertStatus(202);

        $code = end($s->sent)[1];
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 3; $i++) {
            $this->api('POST', '/auth/phone/verify', ['phone' => '+998907778899', 'code' => $wrong])->assertStatus(422);
        }
        $this->api('POST', '/auth/phone/verify', ['phone' => '+998907778899', 'code' => $code])->assertStatus(429)->assertJsonPath('code', 'otp_blocked');
    }

    public function test_bad_phone_format(): void
    {
        $this->fakeSender();
        $this->api('POST', '/auth/phone/request', ['phone' => '901234567'])->assertStatus(422)->assertJsonPath('code', 'invalid_phone');
    }

    public function test_enabled_without_a_provider_fails_closed_and_does_not_burn_the_quota(): void
    {
        config(['profile.auth.phone_otp.enabled' => true]);
        $this->api('POST', '/auth/phone/request', ['phone' => '+998901234567'])->assertStatus(503)->assertJsonPath('code', 'provider_not_configured');
        $this->assertDatabaseCount('otp_challenges', 0);
    }
}
