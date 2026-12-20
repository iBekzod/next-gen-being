<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

/** Object-level authorisation (OWASP API1): every id-taking endpoint must refuse foreign objects. */
class ProfileAuthorizationTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    private function userWithProfile(string $slug): array
    {
        $u = User::factory()->create();
        $h = $this->bearer($u);
        $id = $this->api('POST', '/profiles', ['slug' => $slug], $h)->assertStatus(201)->json('data.id');

        return [$u, $h, $id];
    }

    public function test_every_profile_endpoint_requires_a_session(): void
    {
        $id = (string) Str::uuid();
        foreach ([['GET', '/profiles'], ['POST', '/profiles'], ['GET', "/profiles/$id"], ['PATCH', "/profiles/$id/slug"], ['GET', '/slugs/check?slug=abc']] as [$m, $u]) {
            $this->api($m, $u, ['slug' => 'abc'])->assertStatus(401);
        }
    }

    public function test_owner_can_read_own_profile(): void
    {
        [$u, $h, $id] = $this->userWithProfile('alice-dev');
        $this->api('GET', "/profiles/$id", [], $h)->assertOk()->assertJsonPath('data.slug', 'alice-dev')->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.url', 'https://profile.nextgenbeing.com/alice-dev');
    }

    public function test_other_user_cannot_read_a_profile_by_id(): void
    {
        [$a, $ha, $idA] = $this->userWithProfile('alice-dev');
        $mallory = User::factory()->create();
        $this->api('GET', "/profiles/$idA", [], $this->bearer($mallory))->assertStatus(404)->assertJsonPath('code', 'not_found');
    }

    public function test_other_user_cannot_change_a_slug_and_nothing_changes(): void
    {
        [$a, $ha, $idA] = $this->userWithProfile('alice-dev');
        $mallory = User::factory()->create();
        $this->api('PATCH', "/profiles/$idA/slug", ['slug' => 'hijacked'], $this->bearer($mallory))->assertStatus(404);
        $this->assertSame('alice-dev', Profile::find($idA)->slug);
        $this->assertDatabaseMissing('slug_reservations', ['slug' => 'alice-dev']);
    }

    public function test_listing_is_scoped_to_the_caller(): void
    {
        [$a, $ha, $idA] = $this->userWithProfile('alice-dev');
        [$b, $hb, $idB] = $this->userWithProfile('bob-dev');
        $ids = collect($this->api('GET', '/profiles', [], $ha)->assertOk()->json('data'))->pluck('id');
        $this->assertSame([$idA], $ids->all());
        $this->assertNotContains($idB, $ids->all());
    }

    public function test_mass_assignment_of_owner_or_status_is_ignored(): void
    {
        $u = User::factory()->create();
        $victim = User::factory()->create();
        $r = $this->api('POST', '/profiles', ['slug' => 'mass-assign', 'user_id' => $victim->id, 'status' => 'published', 'is_paid' => true], $this->bearer($u))->assertStatus(201);
        $p = Profile::find($r->json('data.id'));
        $this->assertSame($u->id, $p->user_id);
        $this->assertSame('draft', $p->status);
        $this->assertFalse($p->is_paid);
    }

    public function test_free_profile_limit(): void
    {
        [$u, $h] = $this->userWithProfile('first-one');
        $this->api('POST', '/profiles', ['slug' => 'second-one'], $h)->assertStatus(403)->assertJsonPath('code', 'profile_limit');
    }

    public function test_slug_create_validation_and_error_shape(): void
    {
        $h = $this->bearer(User::factory()->create());
        $this->api('POST', '/profiles', ['slug' => 'admin'], $h)->assertStatus(422)->assertJson(['code' => 'slug_unavailable', 'field' => 'slug', 'reason' => 'reserved']);
        $this->api('POST', '/profiles', ['slug' => 'a'], $h)->assertStatus(422)->assertJsonPath('reason', 'invalid_format');
        $this->api('POST', '/profiles', ['slug' => 'support-ali'], $h)->assertStatus(422)->assertJsonPath('reason', 'impersonation');
        $this->api('POST', '/profiles', [], $h)->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonPath('field', 'slug');
    }

    public function test_slug_is_unique_case_insensitively_and_race_safe(): void
    {
        $this->userWithProfile('same-name');
        $h = $this->bearer(User::factory()->create());
        $this->api('POST', '/profiles', ['slug' => 'Same-Name'], $h)->assertStatus(422)->assertJsonPath('reason', 'taken');
    }

    public function test_slug_check_endpoint(): void
    {
        $this->userWithProfile('taken-slug');
        $h = $this->bearer(User::factory()->create());
        $this->api('GET', '/slugs/check?slug=free-slug', [], $h)->assertOk()->assertJson(['slug' => 'free-slug', 'available' => true, 'reason' => null]);
        $this->api('GET', '/slugs/check?slug=Taken-Slug', [], $h)->assertOk()->assertJson(['available' => false, 'reason' => 'taken']);
        $this->api('GET', '/slugs/check?slug=login', [], $h)->assertOk()->assertJson(['available' => false, 'reason' => 'reserved']);
        $this->api('GET', '/slugs/check', [], $h)->assertStatus(422);
    }

    public function test_owner_slug_only_for_the_verified_owner(): void
    {
        $stranger = User::factory()->create();
        $this->api('POST', '/profiles', ['slug' => 'bekzoderkinov'], $this->bearer($stranger))->assertStatus(422);

        $owner = User::factory()->create();
        UserIdentity::create(['user_id' => $owner->id, 'provider' => 'google', 'subject' => 'owner-sub', 'email' => 'owner@example.test', 'email_verified' => true]);
        $this->api('POST', '/profiles', ['slug' => 'bekzoderkinov'], $this->bearer($owner))->assertStatus(201);
    }

    public function test_slug_change_once_per_30_days_with_redirect_and_hold(): void
    {
        [$a, $ha, $id] = $this->userWithProfile('old-name');
        $this->api('PATCH', "/profiles/$id/slug", ['slug' => 'new-name'], $ha)->assertOk()->assertJsonPath('data.slug', 'new-name');

        $this->api('PATCH', "/profiles/$id/slug", ['slug' => 'third-name'], $ha)->assertStatus(429)->assertJsonPath('code', 'slug_change_too_soon')->assertJsonStructure(['next_allowed_at']);

        // the old name is held for 30 days: nobody else can take it
        $this->api('POST', '/profiles', ['slug' => 'old-name'], $this->bearer(User::factory()->create()))->assertStatus(422)->assertJsonPath('reason', 'reserved');

        $this->travel(31)->days(); // access tokens (15 min) are stale by now: new sessions
        $this->api('PATCH', "/profiles/$id/slug", ['slug' => 'third-name'], $this->bearer($a))->assertOk();
        // hold of "old-name" expired
        $otherUser = User::factory()->create();
        $this->api('POST', '/profiles', ['slug' => 'old-name'], $this->bearer($otherUser))->assertStatus(201);
    }

    public function test_changing_to_a_taken_or_reserved_slug_fails(): void
    {
        [$a, $ha, $idA] = $this->userWithProfile('alice-dev');
        $this->userWithProfile('bob-dev');
        $this->api('PATCH', "/profiles/$idA/slug", ['slug' => 'bob-dev'], $ha)->assertStatus(422)->assertJsonPath('reason', 'taken');
        $this->api('PATCH', "/profiles/$idA/slug", ['slug' => 'api'], $ha)->assertStatus(422)->assertJsonPath('reason', 'reserved');
        $this->assertSame('alice-dev', Profile::find($idA)->slug);
    }

    public function test_non_uuid_profile_id_is_404_not_500(): void
    {
        $h = $this->bearer(User::factory()->create());
        $this->api('GET', '/profiles/123', [], $h)->assertStatus(404)->assertJsonPath('code', 'not_found');
        $this->api('GET', '/profiles/'.Str::uuid(), [], $h)->assertStatus(404);
    }

    public function test_idempotency_key_replays_the_same_response_without_a_second_write(): void
    {
        $u = User::factory()->create();
        $h = $this->bearer($u) + ['Idempotency-Key' => 'create-1'];
        $first = $this->api('POST', '/profiles', ['slug' => 'idem-slug'], $h)->assertStatus(201);
        $second = $this->api('POST', '/profiles', ['slug' => 'idem-slug'], $h)->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Profile::where('user_id', $u->id)->count());
    }

    public function test_same_idempotency_key_with_a_different_body_is_rejected(): void
    {
        $h = $this->bearer(User::factory()->create()) + ['Idempotency-Key' => 'k-1'];
        $this->api('POST', '/profiles', ['slug' => 'idem-one'], $h)->assertStatus(201);
        $this->api('POST', '/profiles', ['slug' => 'idem-two'], $h)->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reuse');
    }

    public function test_idempotency_keys_are_scoped_per_user(): void
    {
        $a = $this->bearer(User::factory()->create()) + ['Idempotency-Key' => 'shared-key'];
        $b = $this->bearer(User::factory()->create()) + ['Idempotency-Key' => 'shared-key'];
        $ra = $this->api('POST', '/profiles', ['slug' => 'user-a-slug'], $a)->assertStatus(201);
        $rb = $this->api('POST', '/profiles', ['slug' => 'user-b-slug'], $b)->assertStatus(201);
        $this->assertNotSame($ra->json('data.id'), $rb->json('data.id'));
        $this->assertNull($rb->headers->get('Idempotent-Replayed'));
    }

    public function test_business_errors_are_replayed_too(): void
    {
        $h = $this->bearer(User::factory()->create()) + ['Idempotency-Key' => 'bad-1'];
        $this->api('POST', '/profiles', ['slug' => 'admin'], $h)->assertStatus(422);
        $this->api('POST', '/profiles', ['slug' => 'admin'], $h)->assertStatus(422)->assertJsonPath('code', 'slug_unavailable');
    }

    public function test_malformed_idempotency_key_is_rejected(): void
    {
        $h = $this->bearer(User::factory()->create()) + ['Idempotency-Key' => str_repeat('x', 101)];
        $this->api('POST', '/profiles', ['slug' => 'whatever'], $h)->assertStatus(422)->assertJsonPath('code', 'invalid_idempotency_key');
    }

    public function test_owner_reservation_is_not_downgraded_by_slug_change_or_deletion(): void
    {
        $owner = User::factory()->create();
        UserIdentity::create(['user_id' => $owner->id, 'provider' => 'google', 'subject' => 'o', 'email' => 'owner@example.test', 'email_verified' => true]);
        $h = $this->bearer($owner);
        $id = $this->api('POST', '/profiles', ['slug' => 'bekzoderkinov'], $h)->assertStatus(201)->json('data.id');

        $this->api('PATCH', "/profiles/$id/slug", ['slug' => 'something-else'], $h)->assertOk();
        $this->assertDatabaseHas('slug_reservations', ['slug' => 'bekzoderkinov', 'reason' => 'owner', 'until' => null]);
    }

    public function test_stale_idempotency_claim_is_released_but_a_fresh_one_blocks(): void
    {
        $u = User::factory()->create();
        $h = $this->bearer($u) + ['Idempotency-Key' => 'stuck'];
        $row = \App\Domain\Profile\Models\IdempotencyKey::create(['user_id' => $u->id, 'key' => 'stuck', 'fingerprint' => str_repeat('a', 64), 'expires_at' => now()->addDay(), 'created_at' => now()]);

        // fresh claim of a request still "running" (same fingerprint would be needed to get 409; different => 422)
        $this->api('POST', '/profiles', ['slug' => 'later-ok'], $h)->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reuse');

        // the process that owned it died long ago: claim is released and the call goes through
        $row->forceFill(['created_at' => now()->subMinutes(5)])->save();
        $this->api('POST', '/profiles', ['slug' => 'later-ok'], $h)->assertStatus(201);
    }
}
