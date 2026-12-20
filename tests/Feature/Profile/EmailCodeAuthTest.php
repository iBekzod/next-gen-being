<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Mail\LoginCodeMail;
use App\Domain\Profile\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class EmailCodeAuthTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        Mail::fake();
    }

    private function requestCode(string $email = 'vali@example.test'): string
    {
        $this->api('POST', '/auth/email/request', ['email' => $email])->assertStatus(202);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $m) use (&$code, $email) {
            if ($m->hasTo($email)) {
                $code = $m->code;
            }

            return true;
        });

        return $code;
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    public function test_request_then_verify_logs_in_and_creates_user(): void
    {
        $code = $this->requestCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $r = $this->api('POST', '/auth/email/verify', ['email' => 'Vali@Example.test', 'code' => $code]);
        $r->assertStatus(201)->assertJsonPath('user.email', 'vali@example.test')->assertJsonPath('user.email_verified', true);
        $this->assertDatabaseHas('user_identities', ['provider' => 'email', 'subject' => 'vali@example.test']);
    }

    public function test_code_is_stored_hashed_and_target_is_hashed(): void
    {
        $code = $this->requestCode();
        $row = OtpChallenge::firstOrFail();
        $this->assertNotSame($code, $row->code_hash);
        $this->assertStringNotContainsString('vali@example.test', json_encode($row->getAttributes()));
        $this->assertSame(64, strlen($row->target_hash));
    }

    public function test_code_is_single_use(): void
    {
        $code = $this->requestCode();
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $code])->assertStatus(201);
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $code])->assertStatus(422)->assertJsonPath('code', 'invalid_code');
    }

    public function test_code_expires_after_10_minutes(): void
    {
        $code = $this->requestCode();
        $this->travel(11)->minutes();
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $code])->assertStatus(422)->assertJsonPath('code', 'invalid_code');
    }

    public function test_code_for_another_email_does_not_work(): void
    {
        $code = $this->requestCode('a@example.test');
        $this->api('POST', '/auth/email/verify', ['email' => 'b@example.test', 'code' => $code])->assertStatus(422);
    }

    public function test_three_wrong_codes_block_the_target_for_15_minutes_even_with_the_right_code(): void
    {
        $code = $this->requestCode();
        for ($i = 0; $i < 3; $i++) {
            $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $this->wrong($code)])->assertStatus(422);
        }
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $code])
            ->assertStatus(429)->assertJsonPath('code', 'otp_blocked')->assertHeader('Retry-After');
        $this->api('POST', '/auth/email/request', ['email' => 'vali@example.test'])->assertStatus(429)->assertJsonPath('code', 'otp_blocked');

        $this->travel(16)->minutes();
        $code2 = $this->requestCode();
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $code2])->assertStatus(201);
    }

    public function test_resend_within_60_seconds_is_refused(): void
    {
        $this->requestCode();
        $this->api('POST', '/auth/email/request', ['email' => 'vali@example.test'])->assertStatus(429)->assertJsonPath('code', 'otp_resend_wait');
        $this->travel(61)->seconds();
        $this->api('POST', '/auth/email/request', ['email' => 'vali@example.test'])->assertStatus(202);
    }

    public function test_new_code_invalidates_the_previous_one(): void
    {
        $old = $this->requestCode();
        $this->travel(61)->seconds();
        $this->api('POST', '/auth/email/request', ['email' => 'vali@example.test'])->assertStatus(202);
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $old])->assertStatus(422);
    }

    public function test_daily_limit(): void
    {
        config(['profile.auth.email_code.per_day' => 3]);
        for ($i = 0; $i < 3; $i++) {
            $this->api('POST', '/auth/email/request', ['email' => 'vali@example.test'])->assertStatus(202);
            $this->travel(61)->seconds();
        }
        $this->api('POST', '/auth/email/request', ['email' => 'vali@example.test'])->assertStatus(429)->assertJsonPath('code', 'otp_daily_limit');
    }

    public function test_response_does_not_reveal_whether_the_email_is_registered(): void
    {
        User::factory()->create(['email' => 'known@example.test']);
        $a = $this->api('POST', '/auth/email/request', ['email' => 'known@example.test']);
        $b = $this->api('POST', '/auth/email/request', ['email' => 'unknown@example.test']);
        $this->assertSame($a->status(), $b->status());
        $this->assertSame($a->json(), $b->json());
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->api('POST', '/auth/email/request', ['email' => 'nope'])->assertStatus(422)->assertJsonPath('code', 'invalid_email');
        $this->api('POST', '/auth/email/verify', ['email' => 'a@example.test', 'code' => '12ab'])->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonPath('field', 'code');
    }

    public function test_existing_verified_user_can_sign_in_by_code_and_keeps_their_password(): void
    {
        $u = User::factory()->create(['email' => 'real@example.test', 'email_verified_at' => now()]);
        $hash = $u->password;
        $code = $this->requestCode('real@example.test');
        $this->api('POST', '/auth/email/verify', ['email' => 'real@example.test', 'code' => $code])->assertOk()->assertJsonPath('user.id', (string) $u->id);
        $this->assertSame($hash, $u->fresh()->password);
    }

    public function test_pre_hijack_squatter_account_is_neutralised(): void
    {
        // attacker registered the victim's address with a password they know, email never verified
        $squatter = User::factory()->unverified()->create(['email' => 'victim@example.test', 'password' => Hash::make('attacker-pass')]);
        $attackerToken = $squatter->createToken('blog')->plainTextToken;

        $code = $this->requestCode('victim@example.test');
        $this->api('POST', '/auth/email/verify', ['email' => 'victim@example.test', 'code' => $code])->assertOk();

        $squatter->refresh();
        $this->assertNotNull($squatter->email_verified_at);
        $this->assertFalse(Hash::check('attacker-pass', $squatter->password));
        $this->assertSame(0, $squatter->tokens()->where('name', 'blog')->count());
        $this->assertNull(\Laravel\Sanctum\PersonalAccessToken::findToken($attackerToken));
    }

    public function test_user_with_other_method_is_not_taken_over_via_a_different_provider_but_code_proves_mailbox(): void
    {
        // google identity already owns ali@..., code login for the same mailbox signs into THAT user (no 2nd user)
        $this->googleLogin()->assertStatus(201);
        $code = $this->requestCode('ali@example.test');
        $r = $this->api('POST', '/auth/email/verify', ['email' => 'ali@example.test', 'code' => $code])->assertOk();
        $this->assertSame(1, User::where('email', 'ali@example.test')->count());
        $this->assertCount(2, $r->json('user.identities'));
    }

    public function test_a_stranger_cannot_lock_the_owner_out_from_another_ip(): void
    {
        $code = $this->requestCode();
        for ($i = 0; $i < 3; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
            $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $this->wrong($code)])->assertStatus(422);
        }
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => $this->wrong($code)])->assertStatus(429); // attacker IP blocked
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7']);
        // the real owner on a different IP: the challenge was burned by the attacker, but requesting a new code is not blocked
        $this->travel(61)->seconds();
        $this->api('POST', '/auth/email/request', ['email' => 'vali@example.test'])->assertStatus(202);
    }

    public function test_distributed_guessing_hits_the_per_target_ceiling(): void
    {
        config(['profile.auth.email_code.max_attempts' => 3]);
        $this->requestCode();
        for ($i = 0; $i < 15; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.($i + 1)]);
            $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => '000000']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99']);
        $this->api('POST', '/auth/email/verify', ['email' => 'vali@example.test', 'code' => '000000'])->assertStatus(429)->assertJsonPath('code', 'otp_blocked');
    }
}
