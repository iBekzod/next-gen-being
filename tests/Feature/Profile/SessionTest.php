<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    private function login(): array
    {
        return $this->googleLogin()->json();
    }

    private function refresh(string $rt)
    {
        return $this->api('POST', '/auth/refresh', ['refresh_token' => $rt]);
    }

    private function me(string $access)
    {
        return $this->api('GET', '/me', [], ['Authorization' => 'Bearer '.$access]);
    }

    public function test_refresh_rotates_and_old_access_dies(): void
    {
        $s = $this->login();
        $r = $this->refresh($s['refresh_token'])->assertOk();

        $this->assertNotSame($s['refresh_token'], $r->json('refresh_token'));
        $this->assertNotSame($s['access_token'], $r->json('access_token'));
        $this->me($r->json('access_token'))->assertOk();
        $this->me($s['access_token'])->assertStatus(401);
        // one family, chain of two rows
        $this->assertSame(1, RefreshToken::distinct('family_id')->count('family_id'));
        $this->assertNotNull(RefreshToken::whereNotNull('rotated_at')->first()->replaced_by_id);
    }

    public function test_reusing_a_rotated_refresh_token_revokes_the_whole_family(): void
    {
        $s = $this->login();
        $r1 = $this->refresh($s['refresh_token'])->assertOk()->json();

        // thief (or buggy client) replays the first token
        $this->refresh($s['refresh_token'])->assertStatus(401)->assertJsonPath('code', 'refresh_reused');

        // the legitimately rotated token and its access token are dead too
        $this->refresh($r1['refresh_token'])->assertStatus(401);
        $this->me($r1['access_token'])->assertStatus(401);
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
    }

    public function test_other_devices_survive_a_reuse_in_one_family(): void
    {
        $a = $this->login();
        $u = User::where('email', 'ali@example.test')->first();
        [$hB, $tB] = $this->profileSession($u);

        $this->refresh($a['refresh_token'])->assertOk();
        $this->refresh($a['refresh_token'])->assertStatus(401); // reuse on device A
        $this->refresh($tB['refresh_token'])->assertOk();       // device B untouched
    }

    public function test_unknown_garbage_and_expired_refresh_tokens(): void
    {
        $this->refresh('pbr_garbage')->assertStatus(401)->assertJsonPath('code', 'invalid_refresh');
        $this->api('POST', '/auth/refresh', [])->assertStatus(422);

        $s = $this->login();
        $this->travel(61)->days();
        $this->refresh($s['refresh_token'])->assertStatus(401)->assertJsonPath('code', 'refresh_expired');
    }

    public function test_access_token_expires_after_15_minutes(): void
    {
        $s = $this->login();
        $this->me($s['access_token'])->assertOk();
        $this->travel(16)->minutes();
        $this->me($s['access_token'])->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        // but refresh still works
        $this->refresh($s['refresh_token'])->assertOk();
    }

    public function test_default_ttls_match_the_spec(): void
    {
        $s = $this->login();
        $this->assertEqualsWithDelta(15 * 60, now()->diffInSeconds($s['access_expires_at'], false), 5);
        $this->assertEqualsWithDelta(60 * 86400, now()->diffInSeconds($s['refresh_expires_at'], false), 5);
    }

    public function test_logout_revokes_only_this_session_via_bearer_or_refresh_token(): void
    {
        $s = $this->login();
        $u = User::where('email', 'ali@example.test')->first();
        [$hB, $tB] = $this->profileSession($u);

        $this->api('POST', '/auth/logout', [], ['Authorization' => 'Bearer '.$s['access_token']])->assertNoContent();
        $this->me($s['access_token'])->assertStatus(401);
        $this->refresh($s['refresh_token'])->assertStatus(401);
        $this->me($tB['access_token'])->assertOk();

        // logout with an expired access token, using the refresh token
        $this->api('POST', '/auth/logout', ['refresh_token' => $tB['refresh_token']])->assertNoContent();
        $this->refresh($tB['refresh_token'])->assertStatus(401);
    }

    public function test_logout_with_someone_elses_family_does_nothing(): void
    {
        $a = $this->login();
        $other = User::factory()->create();
        [$h, $t] = $this->profileSession($other);
        // random refresh token of nobody: no effect, no error leak
        $this->api('POST', '/auth/logout', ['refresh_token' => 'pbr_nope'])->assertNoContent();
        $this->me($a['access_token'])->assertOk();
        $this->me($t['access_token'])->assertOk();
    }

    public function test_logout_all_kills_every_device(): void
    {
        $s = $this->login();
        $u = User::where('email', 'ali@example.test')->first();
        [$hB, $tB] = $this->profileSession($u);

        $this->api('POST', '/auth/logout-all', [], ['Authorization' => 'Bearer '.$s['access_token']])->assertNoContent();
        $this->me($tB['access_token'])->assertStatus(401);
        $this->refresh($s['refresh_token'])->assertStatus(401);
        $this->refresh($tB['refresh_token'])->assertStatus(401);
    }

    public function test_devices_list_and_revoke(): void
    {
        $s = $this->login();
        $u = User::where('email', 'ali@example.test')->first();
        [$hB, $tB] = $this->profileSession($u);

        $list = $this->api('GET', '/auth/devices', [], ['Authorization' => 'Bearer '.$s['access_token']])->assertOk();
        $this->assertCount(2, $list->json('data'));
        $this->assertSame(1, collect($list->json('data'))->where('current', true)->count());
        $this->assertArrayNotHasKey('refresh_token', $list->json('data.0'));

        $other = collect($list->json('data'))->firstWhere('current', false);
        $this->api('DELETE', '/auth/devices/'.$other['id'], [], ['Authorization' => 'Bearer '.$s['access_token']])->assertNoContent();
        $this->me($tB['access_token'])->assertStatus(401);
    }

    public function test_cannot_revoke_another_users_device(): void
    {
        $a = $this->login();
        $victim = User::factory()->create();
        [$hV, $tV] = $this->profileSession($victim);
        $family = RefreshToken::where('user_id', $victim->id)->value('family_id');

        $this->api('DELETE', '/auth/devices/'.$family, [], ['Authorization' => 'Bearer '.$a['access_token']])->assertStatus(404);
        $this->me($tV['access_token'])->assertOk();
        $this->api('DELETE', '/auth/devices/'.\Illuminate\Support\Str::uuid(), [], ['Authorization' => 'Bearer '.$a['access_token']])->assertStatus(404);
    }

    public function test_a_blog_api_token_cannot_use_the_profile_api(): void
    {
        $u = User::factory()->create();
        $blog = $u->createToken('blog-api')->plainTextToken; // wildcard ability, same user
        $this->me($blog)->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
    }

    public function test_requests_without_or_with_bad_bearer_get_401_envelope(): void
    {
        $this->api('GET', '/me')->assertStatus(401)->assertJsonPath('code', 'unauthenticated')->assertJsonStructure(['code', 'message', 'field']);
        $this->me('1|garbage')->assertStatus(401);
    }

    public function test_refresh_token_is_not_stored_in_clear(): void
    {
        $s = $this->login();
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $s['refresh_token']]);
        $this->assertNull(PersonalAccessToken::where('token', $s['access_token'])->first());
    }

    public function test_deactivated_user_cannot_refresh(): void
    {
        $s = $this->login();
        User::where('email', 'ali@example.test')->update(['is_active' => false]);
        $this->refresh($s['refresh_token'])->assertStatus(401);
        $this->me($s['access_token'])->assertStatus(401);
    }

    public function test_profile_tokens_are_rejected_by_the_main_site_api(): void
    {
        $s = $this->login();
        $this->json('GET', 'https://nextgenbeing.com/api/v1/user/profile', [], ['Authorization' => 'Bearer '.$s['access_token']])->assertStatus(401);
        // while a normal blog token still reaches the controller (not 401)
        $blog = User::factory()->create()->createToken('blog-api')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->assertNotSame(401, $this->json('GET', 'https://nextgenbeing.com/api/v1/user/profile', [], ['Authorization' => 'Bearer '.$blog])->status());
    }

    public function test_logout_rejects_non_string_refresh_token(): void
    {
        $this->api('POST', '/auth/logout', ['refresh_token' => ['x']])->assertStatus(422);
    }
}
