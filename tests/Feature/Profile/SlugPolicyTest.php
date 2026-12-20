<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\SlugReservation;
use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Services\SlugPolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class SlugPolicyTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    private function check(string $slug, ?User $u = null): array
    {
        return app(SlugPolicy::class)->check($slug, $u);
    }

    public function test_format_rules(): void
    {
        foreach (['ab', str_repeat('a', 41), '-abc', 'abc-', 'a--b', 'a_b', 'a b', 'üzbek', 'ab.c', ''] as $bad) {
            $this->assertSame(SlugPolicy::INVALID, $this->check($bad)['code'], "slug [$bad]");
        }
        foreach (['abc', 'ali-valiyev', 'a1b2', str_repeat('a', 40), 'my-cv-2026'] as $ok) {
            $this->assertTrue($this->check($ok)['available'], "slug [$ok]");
        }
    }

    public function test_uppercase_is_normalised(): void
    {
        $this->assertTrue($this->check('Ali-Valiyev')['available']);
    }

    public function test_reserved_names_are_refused(): void
    {
        foreach (['app', 'login', 'api', 'admin', 'www', 'ru', 'uz', 'en', 'bekzod', 'nextgenbeing'] as $r) {
            $this->assertFalse($this->check($r)['available'], $r);
        }
        $this->assertSame(SlugPolicy::RESERVED, $this->check('admin')['code']);
    }

    public function test_impersonation_and_lookalikes_are_refused(): void
    {
        foreach (['admin-support', 'support-team', 'ali-official', 'adm1n', 'l0gin', 'nextgenbeing-hr', 'n3xtgenbeing', 'foo-google', 'g00gle-hr', 'elonmusk', 'durov'] as $s) {
            $this->assertFalse($this->check($s)['available'], $s);
        }
        $this->assertSame(SlugPolicy::IMPERSONATION, $this->check('support-ali')['code']);
        // not over-blocking ordinary names
        foreach (['alisher', 'alisher2', 'dilnoza-karimova', 'helpful-dev'] as $s) {
            $this->assertTrue($this->check($s)['available'], $s);
        }
    }

    public function test_taken_includes_soft_deleted(): void
    {
        $u = User::factory()->create();
        $p = new Profile(['slug' => 'taken-one']);
        $p->user_id = $u->id;
        $p->save();
        $this->assertSame(SlugPolicy::TAKEN, $this->check('taken-one')['code']);
        $p->delete();
        $this->assertSame(SlugPolicy::TAKEN, $this->check('taken-one')['code']);
        // the owner renaming/keeping its own slug is not blocked by itself
        $this->assertTrue(app(SlugPolicy::class)->check('taken-one', $u, $p->id)['available']);
    }

    public function test_active_hold_blocks_others_but_not_the_holder(): void
    {
        [$holder, $other] = User::factory()->count(2)->create();
        SlugReservation::create(['slug' => 'held-name', 'reason' => 'deleted_hold', 'holder_user_id' => $holder->id, 'until' => now()->addDays(10)]);

        $this->assertSame(SlugPolicy::RESERVED, $this->check('held-name', $other)['code']);
        $this->assertTrue($this->check('held-name', $holder)['available']);

        $this->travel(11)->days();
        $this->assertTrue($this->check('held-name', $other)['available']);
    }

    public function test_owner_slug_is_only_for_the_verified_owner_email(): void
    {
        $this->assertDatabaseHas('slug_reservations', ['slug' => 'bekzoderkinov', 'reason' => 'owner', 'until' => null]);

        $stranger = User::factory()->create();
        $this->assertFalse($this->check('bekzoderkinov', $stranger)['available']);
        $this->assertFalse($this->check('bekzoderkinov', null)['available']);

        $owner = User::factory()->create();
        // unverified owner email does not count
        UserIdentity::create(['user_id' => $owner->id, 'provider' => 'google', 'subject' => 'o1', 'email' => 'owner@example.test', 'email_verified' => false]);
        $this->assertFalse($this->check('bekzoderkinov', $owner)['available']);

        UserIdentity::where('user_id', $owner->id)->update(['email_verified' => true]);
        $this->assertTrue($this->check('bekzoderkinov', $owner)['available']);
    }

    public function test_owner_slug_stays_blocked_when_owner_email_is_not_configured(): void
    {
        config(['profile.owner_email' => null]);
        $u = User::factory()->create();
        UserIdentity::create(['user_id' => $u->id, 'provider' => 'email', 'subject' => 'x@example.test', 'email' => '', 'email_verified' => true]);
        $this->assertFalse($this->check('bekzoderkinov', $u)['available']);
    }
}
