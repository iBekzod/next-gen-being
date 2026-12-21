<?php

namespace Tests\Feature\ProfileM2;

use App\Domain\Profile\Ai\FakeProvider;
use App\Domain\Profile\Models\IdempotencyKey;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Services\AppConfigService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class VersionsApiTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    private User $user;
    private array $h;
    private string $pid;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        app(FakeProvider::class)->calls = [];
        $c = app(AppConfigService::class);
        $c->set('ai', ['enabled' => true, 'daily_calls_limit' => 1000]);
        $c->set('quotas', ['chat_per_day' => 500, 'chat_per_month' => 500]);
        config(['profile.rate_limits.chat_per_minute' => 1000]);
        $this->user = User::factory()->create(['created_at' => now()->subDays(3)]);
        $this->h = $this->bearer($this->user);
        $this->pid = $this->api('POST', '/profiles', ['slug' => 'ver-'.Str::lower(Str::random(6))], $this->h)->json('data.id');
    }

    private function say(string $t, ?array $h = null, ?string $pid = null)
    {
        return $this->api('POST', '/profiles/'.($pid ?? $this->pid).'/messages', ['text' => $t], ($h ?? $this->h) + ['Idempotency-Key' => 'm-'.(++$this->n)]);
    }

    private function restore(int $v, ?string $key = null, ?array $h = null, ?string $pid = null)
    {
        return $this->api('POST', '/profiles/'.($pid ?? $this->pid)."/versions/$v/restore", [], ($h ?? $this->h) + ['Idempotency-Key' => $key ?? 'r-'.(++$this->n)]);
    }

    public function test_list_is_newest_first_with_summary_reason_and_current_flag(): void
    {
        $this->say("name: Ali\nskill: PHP");
        $this->say('name: Ali V');
        $this->say('just a question'); // no patch: no version
        $r = $this->api('GET', "/profiles/{$this->pid}/versions", [], $this->h)->assertOk();
        $rows = $r->json('data');
        $this->assertSame([2, 1, 0], array_column($rows, 'version'));
        $this->assertSame(['chat', 'chat', 'manual'], array_column($rows, 'reason'));
        $this->assertTrue($rows[0]['current']);
        $this->assertFalse($rows[1]['current']);
        $this->assertNotNull($rows[0]['message_id']);
        $this->assertStringContainsString('Ali V', $rows[0]['summary']);
        $this->assertStringContainsString('PHP', $rows[1]['summary']);
        $this->assertNull($rows[2]['message_id']);
        $this->assertArrayHasKey('created_at', $rows[0]);
        $this->assertArrayNotHasKey('data', $rows[0], 'the list never carries the document');
    }

    public function test_list_is_capped_at_20_and_scoped_to_the_owner(): void
    {
        foreach (range(1, 23) as $i) {
            $this->say("name: P$i")->assertOk();
        }
        $this->assertCount(20, $this->api('GET', "/profiles/{$this->pid}/versions", [], $this->h)->json('data'));
        $o = $this->bearer(User::factory()->create());
        $this->api('GET', "/profiles/{$this->pid}/versions", [], $o)->assertNotFound();
    }

    public function test_restore_makes_a_new_version_with_the_old_content_and_costs_nothing(): void
    {
        $this->say('name: First')->assertOk();
        $this->say('name: Second')->assertOk();
        $used = (int) DB::table('quota_usage')->sum('chat_count');
        $r = $this->restore(1)->assertOk();
        $r->assertJsonPath('data.profile.version', 3)->assertJsonPath('data.profile.data.name', 'First');
        $this->assertSame('First', Profile::find($this->pid)->data_json['name']);
        $this->assertSame('restore', DB::table('profile_versions')->where('version', 3)->value('reason'));
        $this->assertSame($used, (int) DB::table('quota_usage')->sum('chat_count'));
        // the last chat patch is no longer undoable (version moved on)
        $mid = ProfileMessage::where('role', 'assistant')->orderByDesc('created_at')->value('id');
        $this->api('POST', "/profiles/{$this->pid}/messages/$mid/undo", [], $this->h + ['Idempotency-Key' => 'u1'])->assertStatus(409)->assertJsonPath('code', 'undo_stale');
    }

    public function test_restore_of_the_empty_baseline_and_of_the_current_version(): void
    {
        $this->say('name: Someone')->assertOk();
        $this->restore(0)->assertOk()->assertJsonPath('data.profile.data.name', '')->assertJsonPath('data.profile.version', 2);
        $this->restore(2)->assertStatus(409)->assertJsonPath('code', 'already_current');
    }

    public function test_restore_requires_a_key_replays_and_hides_other_users_and_unknown_versions(): void
    {
        $this->say('name: A');
        $this->say('name: B');
        $this->api('POST', "/profiles/{$this->pid}/versions/1/restore", [], $this->h)->assertStatus(400)->assertJsonPath('code', 'idempotency_key_required');
        $a = $this->restore(1, 'same')->assertOk();
        $b = $this->restore(1, 'same')->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(3, $b->json('data.profile.version'), 'replay does not restore twice');
        $this->assertSame(3, Profile::find($this->pid)->version);
        $this->assertStringNotContainsString('"A"', json_encode(IdempotencyKey::first()->response_body));
        $this->restore(99)->assertNotFound();
        $o = $this->bearer(User::factory()->create());
        $this->restore(1, 'o1', $o)->assertNotFound();
        $this->assertSame(0, IdempotencyKey::where('key', 'o1')->count());
    }

    public function test_restore_is_blocked_while_deletion_is_pending(): void
    {
        $this->say('name: A');
        \App\Domain\Profile\Models\ProfileAccount::updateOrCreate(['user_id' => $this->user->id], ['deletion_requested_at' => now(), 'purge_after' => now()->addDays(30)]);
        $this->restore(0)->assertStatus(423);
        $this->api('GET', "/profiles/{$this->pid}/versions", [], $this->h)->assertStatus(423);
    }
}
