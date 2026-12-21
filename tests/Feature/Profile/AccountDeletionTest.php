<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Jobs\RevokeAppleTokenJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    /** @return array{0:User,1:array,2:Profile} a user with a PUBLISHED profile */
    private function publishedUser(string $slug = 'delete-me'): array
    {
        $u = User::factory()->create();
        $h = $this->bearer($u);
        $id = $this->api('POST', '/profiles', ['slug' => $slug], $h)->json('data.id');
        Profile::whereKey($id)->update(['status' => 'published', 'published_at' => now()]);

        return [$u, $h, Profile::find($id)];
    }

    private function publicGet(string $slug)
    {
        return $this->get('https://profile.nextgenbeing.com/'.$slug);
    }

    public function test_public_page_is_visible_only_while_published(): void
    {
        [$u, $h, $p] = $this->publishedUser('visible-now');
        $this->publicGet('visible-now')->assertOk();
        $this->publicGet('no-such-slug')->assertNotFound();
        Profile::whereKey($p->id)->update(['status' => 'draft']);
        $this->publicGet('visible-now')->assertNotFound();
        Profile::whereKey($p->id)->update(['status' => 'suspended']);
        $this->publicGet('visible-now')->assertNotFound();
    }

    public function test_delete_requires_explicit_confirmation(): void
    {
        [$u, $h] = $this->publishedUser();
        $this->api('DELETE', '/me', [], $h)->assertStatus(422);
        $this->api('DELETE', '/me', ['confirm' => 'yes'], $h)->assertStatus(422);
        $this->assertDatabaseHas('profiles', ['user_id' => $u->id, 'deleted_at' => null]);
    }

    public function test_delete_hides_the_page_immediately_and_logs_out_everywhere(): void
    {
        Queue::fake();
        [$u, $h, $p] = $this->publishedUser();
        [$h2, $t2] = $this->profileSession($u);

        $r = $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        $this->assertEqualsWithDelta(30 * 86400, now()->diffInSeconds($r->json('pending_deletion.purge_after'), false), 60);

        $this->publicGet('delete-me')->assertNotFound();
        $this->api('GET', '/me', [], $h)->assertStatus(401);
        $this->api('POST', '/auth/refresh', ['refresh_token' => $t2['refresh_token']])->assertStatus(401);
        $this->assertSoftDeleted('profiles', ['id' => $p->id]);
    }

    public function test_slug_is_held_for_90_days_after_deletion(): void
    {
        Queue::fake();
        [$u, $h] = $this->publishedUser();
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);

        $stranger = User::factory()->create();
        $this->api('POST', '/profiles', ['slug' => 'delete-me'], $this->bearer($stranger))->assertStatus(422)->assertJsonPath('reason', 'taken');

        $this->travel(31)->days();
        Artisan::call('profile:prune'); // profile row purged after 30 d, the 90-day hold remains
        $this->assertSame(0, Profile::withTrashed()->where('slug', 'delete-me')->count());
        $this->api('POST', '/profiles', ['slug' => 'delete-me'], $this->bearer($stranger))->assertStatus(422)->assertJsonPath('reason', 'reserved');

        $this->travel(60)->days(); // day 91
        $this->api('POST', '/profiles', ['slug' => 'delete-me'], $this->bearer($stranger))->assertStatus(201);
    }

    public function test_restore_within_grace_brings_profile_back_as_draft(): void
    {
        Queue::fake();
        [$u, $h, $p] = $this->publishedUser();
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);

        // the person logs in again (any method) and restores
        $this->googleLoginAs($u);
        $h2 = $this->bearer($u);
        $this->api('GET', '/me', [], $h2)->assertOk()->assertJsonStructure(['data' => ['pending_deletion' => ['purge_after']]]);
        $this->api('POST', '/me/restore', [], $h2)->assertOk()->assertJsonPath('data.pending_deletion', null);

        $p->refresh();
        $this->assertNull($p->deleted_at);
        $this->assertSame('draft', $p->status);
        $this->publicGet('delete-me')->assertNotFound(); // not public until explicitly published again
        $this->assertDatabaseMissing('slug_reservations', ['slug' => 'delete-me']);
    }

    private function googleLoginAs(User $u): void
    {
        // pending-deletion users can still obtain a session (needed to restore)
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'google', 'subject' => 'g-sub-1', 'email' => $u->email, 'email_verified' => true]);
        $this->googleLogin(['email' => $u->email])->assertOk();
    }

    public function test_only_me_restore_and_logout_work_while_pending(): void
    {
        Queue::fake();
        [$u, $h] = $this->publishedUser();
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        $h2 = $this->bearer($u);

        $this->api('GET', '/me', [], $h2)->assertOk();
        $this->api('GET', '/profiles', [], $h2)->assertStatus(423)->assertJsonPath('code', 'account_pending_deletion');
        $this->api('POST', '/profiles', ['slug' => 'brand-new'], $h2)->assertStatus(423);
        $this->api('PATCH', '/me', ['name' => 'X'], $h2)->assertStatus(423);
        $this->api('POST', '/auth/logout-all', [], $h2)->assertNoContent();
    }

    public function test_restore_without_pending_deletion_is_409_and_after_the_window_410(): void
    {
        Queue::fake();
        [$u, $h] = $this->publishedUser();
        $this->api('POST', '/me/restore', [], $h)->assertStatus(409)->assertJsonPath('code', 'not_pending_deletion');

        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        $h2 = $this->bearer($u);
        $this->travel(31)->days();
        $h2 = $this->bearer($u);
        $this->api('POST', '/me/restore', [], $h2)->assertStatus(410)->assertJsonPath('code', 'restore_window_closed');
    }

    public function test_delete_is_idempotent(): void
    {
        Queue::fake();
        [$u, $h] = $this->publishedUser();
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        $first = ProfileAccount::where('user_id', $u->id)->first()->purge_after;
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $this->bearer($u))->assertStatus(423); // blocked while pending
        $this->assertEquals($first, ProfileAccount::where('user_id', $u->id)->first()->purge_after);
    }

    public function test_purge_after_30_days_removes_profile_data_and_anonymises_the_user(): void
    {
        Queue::fake();
        [$u, $h, $p] = $this->publishedUser();
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'email', 'subject' => $u->email, 'email' => $u->email, 'email_verified' => true]);
        ProfileAccount::updateOrCreate(['user_id' => $u->id], ['created_via_app' => true]); // signed up through the app
        $email = $u->email;
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);

        $this->travel(29)->days();
        Artisan::call('profile:prune');
        $this->assertNotNull(Profile::withTrashed()->find($p->id), 'not purged inside the grace period');

        $this->travel(2)->days();
        Artisan::call('profile:prune');

        $this->assertNull(Profile::withTrashed()->find($p->id));
        $this->assertSame(0, UserIdentity::where('user_id', $u->id)->count());
        $u->refresh();
        $this->assertNotSame($email, $u->email);
        $this->assertFalse((bool) $u->is_active);
        $this->assertSame('Deleted user', $u->name);
        $this->assertNotNull(ProfileAccount::where('user_id', $u->id)->first()->purged_at);
        // the old address can sign up again as a brand-new user
        $this->assertSame(0, User::where('email', $email)->count());
    }

    public function test_apple_token_revoke_job_is_dispatched_and_calls_apple(): void
    {
        Queue::fake();
        [$u, $h] = $this->publishedUser();
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'apple', 'subject' => 'a1', 'email' => 'x@privaterelay.appleid.test', 'email_verified' => true, 'apple_refresh_token' => 'apple-rt-xyz']);

        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        Queue::assertPushed(RevokeAppleTokenJob::class, fn ($j) => $j->userId === $u->id);
        $this->assertSame('pending', ProfileAccount::where('user_id', $u->id)->value('apple_revoke_state'));

        // run the job against a faked Apple
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($k, $pem);
        config(['profile.auth.apple.team_id' => 'T', 'profile.auth.apple.key_id' => 'K', 'profile.auth.apple.private_key' => $pem, 'profile.auth.apple.client_id' => 'uz.test.app']);
        $this->resetHttpFake();
        Http::fake(['appleid.apple.com/auth/revoke' => Http::response('', 200)]);

        (new RevokeAppleTokenJob($u->id))->handle(app(\App\Domain\Profile\Services\AppleClient::class));

        Http::assertSent(fn ($req) => str_contains($req->url(), '/auth/revoke') && $req['token'] === 'apple-rt-xyz' && $req['token_type_hint'] === 'refresh_token' && ! empty($req['client_secret']));
        $this->assertSame('done', ProfileAccount::where('user_id', $u->id)->value('apple_revoke_state'));
        $this->assertNull(UserIdentity::where('provider', 'apple')->first()->apple_refresh_token);
    }

    public function test_apple_revoke_failure_is_retried_not_swallowed(): void
    {
        [$u] = $this->publishedUser();
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'apple', 'subject' => 'a1', 'apple_refresh_token' => 'apple-rt-xyz']);
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($k, $pem);
        config(['profile.auth.apple.team_id' => 'T', 'profile.auth.apple.key_id' => 'K', 'profile.auth.apple.private_key' => $pem, 'profile.auth.apple.client_id' => 'uz.test.app']);
        $this->resetHttpFake();
        Http::fake(['appleid.apple.com/auth/revoke' => Http::response('{"error":"invalid_client"}', 400)]);

        $this->expectException(\RuntimeException::class);
        (new RevokeAppleTokenJob($u->id))->handle(app(\App\Domain\Profile\Services\AppleClient::class));
    }

    public function test_apple_revoke_is_skipped_and_marked_when_apple_is_not_configured(): void
    {
        Queue::fake();
        [$u, $h] = $this->publishedUser();
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'apple', 'subject' => 'a1', 'apple_refresh_token' => 'apple-rt-xyz']);
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        (new RevokeAppleTokenJob($u->id))->handle(app(\App\Domain\Profile\Services\AppleClient::class));
        $this->assertSame('skipped', ProfileAccount::where('user_id', $u->id)->value('apple_revoke_state'));
    }

    public function test_user_without_apple_does_not_queue_a_job(): void
    {
        Queue::fake();
        [$u, $h] = $this->publishedUser();
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        Queue::assertNotPushed(RevokeAppleTokenJob::class);
    }

    public function test_purge_keeps_the_main_site_account_of_a_pre_existing_user(): void
    {
        Queue::fake();
        // a blog / billing user who only tried the app: created_via_app = false
        $u = User::factory()->create(['email' => 'blog@example.test', 'name' => 'Blog Author']);
        $h = $this->bearer($u);
        $this->api('POST', '/profiles', ['slug' => 'blog-person'], $h)->assertStatus(201);
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'email', 'subject' => 'blog@example.test', 'email' => 'blog@example.test', 'email_verified' => true]);
        ProfileAccount::firstOrCreate(['user_id' => $u->id], ['created_via_app' => false]);
        $pwd = $u->password;

        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        $this->travel(31)->days();
        Artisan::call('profile:prune');

        $u->refresh();
        $this->assertSame('blog@example.test', $u->email);
        $this->assertSame('Blog Author', $u->name);
        $this->assertSame($pwd, $u->password);
        $this->assertTrue((bool) $u->is_active);
        $this->assertSame(0, Profile::withTrashed()->where('user_id', $u->id)->count());
        $this->assertSame(0, UserIdentity::where('user_id', $u->id)->count());
        $this->assertNotNull(ProfileAccount::where('user_id', $u->id)->value('purged_at'));
    }

    public function test_apple_revoke_job_does_nothing_for_a_restored_account(): void
    {
        [$u] = $this->publishedUser();
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'apple', 'subject' => 'a1', 'apple_refresh_token' => 'apple-rt-xyz']);
        ProfileAccount::firstOrCreate(['user_id' => $u->id]); // not pending deletion
        $this->resetHttpFake();
        Http::fake();
        (new RevokeAppleTokenJob($u->id))->handle(app(\App\Domain\Profile\Services\AppleClient::class));
        Http::assertNothingSent();
        $this->assertSame('apple-rt-xyz', UserIdentity::where('provider', 'apple')->first()->apple_refresh_token);
    }

    public function test_purge_waits_for_a_pending_or_failed_apple_revoke(): void
    {
        Queue::fake();
        [$u, $h, $p] = $this->publishedUser();
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'apple', 'subject' => 'a1', 'apple_refresh_token' => 'apple-rt-xyz']);
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $h)->assertStatus(202);
        ProfileAccount::where('user_id', $u->id)->update(['apple_revoke_state' => 'failed']);

        $this->travel(31)->days();
        Artisan::call('profile:prune');
        $this->assertNotNull(Profile::withTrashed()->find($p->id), 'not purged while Apple revoke is unresolved');
        $this->assertSame('apple-rt-xyz', UserIdentity::where('provider', 'apple')->first()->apple_refresh_token);
        Queue::assertPushed(RevokeAppleTokenJob::class);

        $this->travel(15)->days(); // give up after 14 extra days
        Artisan::call('profile:prune');
        $this->assertNull(Profile::withTrashed()->find($p->id));
    }
}
