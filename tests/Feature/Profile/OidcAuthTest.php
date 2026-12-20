<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class OidcAuthTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    private int $baseUsers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        $this->baseUsers = User::count(); // TestCase seeds some users
    }

    public function test_google_first_login_creates_user_and_returns_tokens(): void
    {
        $r = $this->googleLogin();

        $r->assertStatus(201)->assertJsonPath('is_new_user', true)->assertJsonPath('user.email', 'ali@example.test')
            ->assertJsonStructure(['access_token', 'refresh_token', 'access_expires_at', 'refresh_expires_at', 'token_type', 'user' => ['identities']]);
        $u = User::where('email', 'ali@example.test')->firstOrFail();
        $this->assertNotNull($u->email_verified_at);
        $this->assertDatabaseHas('user_identities', ['user_id' => $u->id, 'provider' => 'google', 'subject' => 'g-sub-1']);
        $this->assertDatabaseHas('profile_accounts', ['user_id' => $u->id, 'created_via_app' => true]);
        // the refresh token is stored only as a hash
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $r->json('refresh_token')]);
    }

    public function test_google_second_login_is_same_user_and_200(): void
    {
        $this->googleLogin();
        $this->googleLogin()->assertOk()->assertJsonPath('is_new_user', false);
        $this->assertSame(1, User::where('email', 'ali@example.test')->count());
    }

    public function test_access_token_works_on_me(): void
    {
        $t = $this->googleLogin()->json('access_token');
        $this->api('GET', '/me', [], ['Authorization' => 'Bearer '.$t])->assertOk()->assertJsonPath('data.email', 'ali@example.test');
    }

    public function test_rejects_wrong_audience_issuer_expired_and_foreign_signature(): void
    {
        $this->googleLogin(['aud' => 'someone-elses-app'])->assertStatus(401)->assertJsonPath('code', 'invalid_token');
        $this->googleLogin(['iss' => 'https://evil.example'])->assertStatus(401)->assertJsonPath('code', 'invalid_token');
        $this->googleLogin(['exp' => time() - 3600])->assertStatus(401)->assertJsonPath('code', 'invalid_token');
        $this->googleLogin(['sub' => ''])->assertStatus(401);

        $forged = $this->idToken($this->googleClaims(), $this->makeKey('k1')); // same kid, different private key
        $this->api('POST', '/auth/google', ['id_token' => $forged])->assertStatus(401)->assertJsonPath('code', 'invalid_token');
        $this->api('POST', '/auth/google', ['id_token' => 'not.a.jwt'])->assertStatus(401);
        $this->assertSame($this->baseUsers, User::count());
    }

    public function test_rejects_alg_none_token(): void
    {
        $b = fn ($a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');
        $none = $b(['alg' => 'none', 'typ' => 'JWT']).'.'.$b($this->googleClaims()).'.';
        $this->api('POST', '/auth/google', ['id_token' => $none])->assertStatus(401);
    }

    public function test_unverified_google_email_is_refused(): void
    {
        $this->googleLogin(['email_verified' => false])->assertStatus(401)->assertJsonPath('code', 'email_not_verified');
        $this->assertSame($this->baseUsers, User::count());
    }

    public function test_unconfigured_provider_fails_closed(): void
    {
        config(['profile.auth.google.client_ids' => []]);
        $this->googleLogin()->assertStatus(503)->assertJsonPath('code', 'provider_not_configured');
    }

    public function test_provider_outage_is_503_not_500(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        $this->resetHttpFake();
        Http::fake(['www.googleapis.com/*' => Http::response('boom', 500)]);
        $this->googleLogin()->assertStatus(503)->assertJsonPath('code', 'provider_unavailable');
    }

    public function test_rotated_google_key_is_picked_up_by_refetching_jwks_once(): void
    {
        $this->googleLogin()->assertStatus(201); // caches key k1
        $k2 = $this->makeKey('k2');
        $this->fakeJwks($k2);
        $this->api('POST', '/auth/google', ['id_token' => $this->idToken($this->googleClaims(), $k2)])->assertOk();
    }

    public function test_existing_email_is_never_merged_by_a_new_provider(): void
    {
        $victim = User::factory()->create(['email' => 'ali@example.test']); // e.g. a blog account with a password
        $this->googleLogin()->assertStatus(409)->assertJsonPath('code', 'account_exists')->assertJsonPath('field', 'email');

        $this->assertSame(0, UserIdentity::count());
        $this->assertSame($this->baseUsers + 1, User::count());
        $this->assertNull(UserIdentity::where('user_id', $victim->id)->first());
    }

    public function test_email_match_is_case_insensitive_for_existing_users(): void
    {
        User::factory()->create(['email' => 'Ali@Example.test']);
        $this->googleLogin()->assertStatus(409);
    }

    public function test_existing_blog_google_user_is_recognised_by_sub(): void
    {
        $u = User::factory()->create(['email' => 'old@example.test', 'oauth_provider' => 'google', 'oauth_provider_id' => 'g-sub-1']);
        $this->googleLogin(['email' => 'old@example.test'])->assertOk()->assertJsonPath('user.id', (string) $u->id);
        $this->assertDatabaseHas('user_identities', ['user_id' => $u->id, 'provider' => 'google', 'subject' => 'g-sub-1']);
    }

    public function test_disabled_user_cannot_log_in(): void
    {
        $this->googleLogin()->assertStatus(201);
        User::where('email', 'ali@example.test')->update(['is_active' => false]);
        $this->googleLogin()->assertStatus(403)->assertJsonPath('code', 'account_disabled');
    }

    public function test_google_nonce_when_supplied_must_be_ours_and_matches(): void
    {
        $n = $this->nonce();
        $this->api('POST', '/auth/google', ['id_token' => $this->idToken($this->googleClaims(['nonce' => $n])), 'nonce' => $n])->assertStatus(201);
        // replay of the same token + nonce
        $this->api('POST', '/auth/google', ['id_token' => $this->idToken($this->googleClaims(['nonce' => $n])), 'nonce' => $n])
            ->assertStatus(401)->assertJsonPath('code', 'invalid_nonce');
        // token carries a nonce but the app sent none
        $this->api('POST', '/auth/google', ['id_token' => $this->idToken($this->googleClaims(['nonce' => 'zzz']))])->assertStatus(401);
    }

    public function test_apple_login_with_server_nonce(): void
    {
        $n = $this->nonce();
        $r = $this->api('POST', '/auth/apple', ['id_token' => $this->idToken($this->appleClaims($n)), 'nonce' => $n, 'name' => 'Vali Aliyev']);
        $r->assertStatus(201)->assertJsonPath('user.name', 'Vali Aliyev');
        $this->assertDatabaseHas('user_identities', ['provider' => 'apple', 'subject' => 'a-sub-1']);

        // second login later: Apple sends no email/name any more, identity found by sub
        $n2 = $this->nonce();
        $claims = $this->appleClaims($n2);
        unset($claims['email'], $claims['email_verified']);
        $this->api('POST', '/auth/apple', ['id_token' => $this->idToken($claims), 'nonce' => $n2])->assertOk()->assertJsonPath('is_new_user', false);
    }

    public function test_apple_requires_a_valid_single_use_nonce(): void
    {
        $n = $this->nonce();
        $tok = $this->idToken($this->appleClaims($n));

        $this->api('POST', '/auth/apple', ['id_token' => $tok])->assertStatus(422); // nonce missing
        $this->api('POST', '/auth/apple', ['id_token' => $tok, 'nonce' => 'never-issued'])->assertStatus(401)->assertJsonPath('code', 'invalid_nonce');

        $this->api('POST', '/auth/apple', ['id_token' => $tok, 'nonce' => $n])->assertStatus(201);
        $this->api('POST', '/auth/apple', ['id_token' => $tok, 'nonce' => $n])->assertStatus(401)->assertJsonPath('code', 'invalid_nonce');
    }

    public function test_apple_token_with_other_nonce_is_refused(): void
    {
        $n = $this->nonce();
        $other = $this->nonce();
        $this->api('POST', '/auth/apple', ['id_token' => $this->idToken($this->appleClaims($other)), 'nonce' => $n])
            ->assertStatus(401)->assertJsonPath('code', 'invalid_nonce');
    }

    public function test_apple_authorization_code_is_exchanged_and_stored_encrypted(): void
    {
        $pem = $this->ecKey();
        config(['profile.auth.apple.team_id' => 'TEAM', 'profile.auth.apple.key_id' => 'KID', 'profile.auth.apple.private_key' => $pem, 'profile.auth.apple.client_id' => 'uz.test.app']);
        Http::fake(['appleid.apple.com/auth/token' => Http::response(['refresh_token' => 'apple-rt-123'])] + []);
        $this->fakeJwksKeepingOthers();

        $n = $this->nonce();
        $this->api('POST', '/auth/apple', ['id_token' => $this->idToken($this->appleClaims($n)), 'nonce' => $n, 'authorization_code' => 'code-1'])->assertStatus(201);

        $row = UserIdentity::where('provider', 'apple')->firstOrFail();
        $this->assertSame('apple-rt-123', $row->apple_refresh_token);
        $this->assertStringNotContainsString('apple-rt-123', (string) \DB::table('user_identities')->where('id', $row->id)->value('apple_refresh_token'));
    }

    private function fakeJwksKeepingOthers(): void
    {
        $this->resetHttpFake();
        $jwks = ['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $this->rsa['kid'], 'n' => $this->rsa['n'], 'e' => $this->rsa['e']]]];
        Http::fake([
            'appleid.apple.com/auth/keys' => Http::response($jwks),
            'appleid.apple.com/auth/token' => Http::response(['refresh_token' => 'apple-rt-123']),
        ]);
    }

    private function ecKey(): string
    {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($k, $pem);

        return $pem;
    }

    public function test_google_requires_a_nonce_by_default(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Config::get('profile.auth.google.require_nonce') === false); // helper turned it off
        config(['profile.auth.google.require_nonce' => true]);
        $this->googleLogin()->assertStatus(401)->assertJsonPath('code', 'invalid_nonce');
        $n = $this->nonce();
        $this->api('POST', '/auth/google', ['id_token' => $this->idToken($this->googleClaims(['nonce' => $n])), 'nonce' => $n])->assertStatus(201);
    }
}
