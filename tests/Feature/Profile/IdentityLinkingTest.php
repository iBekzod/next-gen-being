<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Mail\LoginCodeMail;
use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class IdentityLinkingTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    private function emailUser(string $email = 'one@example.test'): array
    {
        $u = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'email', 'subject' => $email, 'email' => $email, 'email_verified' => true]);

        return [$u, $this->bearer($u)];
    }

    public function test_link_requires_a_logged_in_session(): void
    {
        $this->api('POST', '/auth/identities', ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims())])->assertStatus(401);
    }

    public function test_link_google_from_inside_the_session(): void
    {
        [$u, $h] = $this->emailUser();
        $r = $this->api('POST', '/auth/identities', ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims(['email' => 'one@example.test']))], $h);
        $r->assertStatus(201);
        $this->assertCount(2, $r->json('data.identities'));
        $this->assertDatabaseHas('user_identities', ['user_id' => $u->id, 'provider' => 'google', 'subject' => 'g-sub-1']);
        // and now Google login resolves to the same user
        $this->googleLogin(['email' => 'one@example.test'])->assertOk()->assertJsonPath('user.id', (string) $u->id);
    }

    public function test_link_is_idempotent(): void
    {
        [$u, $h] = $this->emailUser();
        $body = ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims(['email' => 'one@example.test']))];
        $this->api('POST', '/auth/identities', $body, $h)->assertStatus(201);
        $this->api('POST', '/auth/identities', $body, $h)->assertStatus(201);
        $this->assertSame(1, UserIdentity::where('user_id', $u->id)->where('provider', 'google')->count());
    }

    public function test_cannot_link_an_identity_that_belongs_to_another_user(): void
    {
        $this->googleLogin()->assertStatus(201); // user A owns g-sub-1
        [$b, $h] = $this->emailUser('bee@example.test');

        $this->api('POST', '/auth/identities', ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims())], $h)
            ->assertStatus(409)->assertJsonPath('code', 'identity_taken');
        $this->assertSame(0, UserIdentity::where('user_id', $b->id)->where('provider', 'google')->count());
    }

    public function test_cannot_link_an_identity_whose_email_belongs_to_another_user(): void
    {
        User::factory()->create(['email' => 'ali@example.test']);
        [$b, $h] = $this->emailUser('bee@example.test');
        $this->api('POST', '/auth/identities', ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims())], $h)
            ->assertStatus(409)->assertJsonPath('code', 'identity_taken');
    }

    public function test_one_identity_per_provider_per_user(): void
    {
        [$u, $h] = $this->emailUser();
        $this->api('POST', '/auth/identities', ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims(['email' => 'one@example.test']))], $h)->assertStatus(201);
        $this->api('POST', '/auth/identities', ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims(['sub' => 'g-other', 'email' => 'one@example.test']))], $h)
            ->assertStatus(409)->assertJsonPath('code', 'provider_already_linked');
    }

    public function test_link_email_by_code_bound_to_the_session_user(): void
    {
        Mail::fake();
        $this->googleLogin()->assertStatus(201);
        $u = User::where('email', 'ali@example.test')->first();
        $h = $this->bearer($u);

        $this->api('POST', '/auth/identities/request', ['provider' => 'email', 'email' => 'work@example.test'], $h)->assertStatus(202);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function ($m) use (&$code) { $code = $m->code; return true; });

        // a code requested for login cannot be used to link, and the logged-in user's link code is not a login code
        $this->api('POST', '/auth/email/verify', ['email' => 'work@example.test', 'code' => $code])->assertStatus(422);
        $this->api('POST', '/auth/identities', ['provider' => 'email', 'email' => 'work@example.test', 'code' => $code], $h)->assertStatus(201);
        $this->assertDatabaseHas('user_identities', ['user_id' => $u->id, 'provider' => 'email', 'subject' => 'work@example.test']);
    }

    public function test_link_code_cannot_be_spent_by_a_different_user(): void
    {
        Mail::fake();
        [$a, $ha] = $this->emailUser('aa@example.test');
        [$b, $hb] = $this->emailUser('bb@example.test');
        UserIdentity::where('user_id', $b->id)->delete(); // b has only a session
        $this->api('POST', '/auth/identities/request', ['provider' => 'email', 'email' => 'shared@example.test'], $ha)->assertStatus(202);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function ($m) use (&$code) { $code = $m->code; return true; });

        $this->api('POST', '/auth/identities', ['provider' => 'email', 'email' => 'shared@example.test', 'code' => $code], $hb)->assertStatus(422);
        $this->assertSame(0, UserIdentity::where('subject', 'shared@example.test')->count());
    }

    public function test_unlink_own_identity_but_never_the_last_one(): void
    {
        [$u, $h] = $this->emailUser();
        $g = $this->api('POST', '/auth/identities', ['provider' => 'google', 'id_token' => $this->idToken($this->googleClaims(['email' => 'one@example.test']))], $h)->json('data.identities');
        $google = collect($g)->firstWhere('provider', 'google');
        $email = collect($g)->firstWhere('provider', 'email');

        $this->api('DELETE', '/auth/identities/'.$google['id'], [], $h)->assertNoContent();
        $this->api('DELETE', '/auth/identities/'.$email['id'], [], $h)->assertStatus(422)->assertJsonPath('code', 'last_identity');
        $this->assertSame(1, UserIdentity::where('user_id', $u->id)->count());
    }

    public function test_cannot_unlink_someone_elses_identity(): void
    {
        [$a, $ha] = $this->emailUser('aa@example.test');
        [$b, $hb] = $this->emailUser('bb@example.test');
        $victimIdentity = UserIdentity::where('user_id', $a->id)->first();

        $this->api('DELETE', '/auth/identities/'.$victimIdentity->id, [], $hb)->assertStatus(404);
        $this->assertDatabaseHas('user_identities', ['id' => $victimIdentity->id]);
    }

    public function test_me_never_leaks_other_peoples_identities_or_secrets(): void
    {
        [$a, $ha] = $this->emailUser('aa@example.test');
        [$b, $hb] = $this->emailUser('bb@example.test');
        UserIdentity::where('user_id', $a->id)->update(['apple_refresh_token' => 'SECRET-APPLE']);
        $body = $this->api('GET', '/me', [], $hb)->assertOk()->getContent();
        $this->assertStringNotContainsString('aa@example.test', $body);
        $this->assertStringNotContainsString('SECRET-APPLE', $body);
        $this->assertStringNotContainsString('password', $body);
    }

    public function test_unlinking_google_also_clears_the_legacy_blog_link(): void
    {
        $u = User::factory()->create(['email' => 'old@example.test', 'oauth_provider' => 'google', 'oauth_provider_id' => 'g-sub-1']);
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'email', 'subject' => 'old@example.test', 'email' => 'old@example.test', 'email_verified' => true]);
        $this->googleLogin(['email' => 'old@example.test'])->assertOk(); // legacy match creates the identity
        $google = UserIdentity::where('user_id', $u->id)->where('provider', 'google')->firstOrFail();

        $this->api('DELETE', '/auth/identities/'.$google->id, [], $this->bearer($u))->assertNoContent();
        $this->assertNull($u->fresh()->oauth_provider_id);
        $this->googleLogin(['email' => 'old@example.test'])->assertStatus(409); // no silent re-link
    }
}
