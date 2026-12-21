<?php

namespace Tests\Feature\ProfileM2;

use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Services\AppConfigService;
use App\Domain\Profile\Services\QuotaPeriod;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class SchemaAndConfigTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    private function profileId(?User $u = null): array
    {
        $u ??= User::factory()->create();
        $id = $this->api('POST', '/profiles', ['slug' => 'p-'.Str::lower(Str::random(8))], $this->bearer($u))->json('data.id');

        return [$u, $id];
    }

    public function test_all_m2_tables_and_columns_exist(): void
    {
        foreach (['profile_messages', 'profile_versions', 'profile_assets', 'ai_jobs', 'quota_usage', 'quota_reservations', 'exports'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->assertTrue(Schema::hasColumns('profiles', ['version', 'profile_lang']));
        $this->assertTrue(Schema::hasColumns('ai_jobs', ['status', 'started_at', 'finished_at', 'input_encrypted', 'cost_micro_usd', 'error_code']));
        $this->assertTrue(Schema::hasColumns('profile_messages', ['status', 'version_before', 'version_after', 'undone_at', 'job_id']));
    }

    public function test_profile_defaults_to_version_zero(): void
    {
        [, $id] = $this->profileId();
        $this->assertSame(0, (int) DB::table('profiles')->where('id', $id)->value('version'));
    }

    public function test_only_one_running_chat_job_per_profile_is_allowed_and_insert_or_ignore_does_not_poison_the_transaction(): void
    {
        [$u, $pid] = $this->profileId();
        $row = fn (string $status, string $kind = 'chat') => ['id' => (string) Str::uuid(), 'profile_id' => $pid, 'user_id' => $u->id, 'kind' => $kind, 'status' => $status, 'created_at' => now(), 'updated_at' => now()];

        DB::transaction(function () use ($row) {
            $this->assertSame(1, DB::table('ai_jobs')->insertOrIgnore($row('running')));
            $this->assertSame(0, DB::table('ai_jobs')->insertOrIgnore($row('running')), 'second running chat job ignored');
            // the PG transaction is still usable afterwards (no 25P02)
            $this->assertSame(1, DB::table('ai_jobs')->where('status', 'running')->count());
            $this->assertSame(1, DB::table('ai_jobs')->insertOrIgnore($row('done')));
            $this->assertSame(1, DB::table('ai_jobs')->insertOrIgnore($row('running', 'cv')));
        });
    }

    public function test_the_plain_insert_violates_the_partial_unique_index(): void
    {
        [$u, $pid] = $this->profileId();
        $mk = fn () => AiJob::create(['profile_id' => $pid, 'user_id' => $u->id, 'kind' => 'chat', 'status' => 'running', 'started_at' => now()]);
        $mk();
        $this->expectException(QueryException::class);
        $mk();
    }

    public function test_exports_status_enum_accepts_expired_and_rejects_nonsense(): void
    {
        [$u, $pid] = $this->profileId();
        $ins = fn (string $s) => DB::table('exports')->insert(['id' => (string) Str::uuid(), 'profile_id' => $pid, 'user_id' => $u->id, 'format' => 'pdf', 'paper' => 'a4',
            'profile_version' => 1, 'status' => $s, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['queued', 'rendering', 'ready', 'failed', 'expired'] as $s) {
            $this->assertTrue($ins($s), $s);
        }
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $ins('bogus'));
    }

    public function test_app_config_dotted_keys_need_getPath_and_get_with_a_dot_is_null(): void
    {
        $c = app(AppConfigService::class);
        $this->assertSame(30, $c->getPath('quotas.chat_per_month'));
        $this->assertSame(5, $c->getPath('quotas.files_per_month'));
        $this->assertSame(10, $c->getPath('quotas.chat_per_day'));
        $this->assertSame(20, $c->getPath('quotas.ai_new_account_per_ip_per_day'));
        $this->assertFalse($c->getPath('ai.enabled'));
        $this->assertNull($c->getPath('ai.daily_calls_limit'));
        $this->assertSame(30, $c->get('quotas')['chat_per_month']);
        $this->assertNull($c->get('quotas.chat_per_month'), 'get() takes a top-level key; the dotted form silently returns null');
        $c->set('quotas', ['chat_per_month' => 99]);
        $this->assertSame(99, $c->getPath('quotas.chat_per_month'));
        $this->assertSame(5, $c->getPath('quotas.files_per_month'), 'partial override keeps the other defaults');
    }

    public function test_public_config_does_not_leak_ai_switches(): void
    {
        $r = $this->api('GET', '/config')->assertOk();
        $this->assertArrayNotHasKey('ai', $r->json());
        $this->assertArrayNotHasKey('ai_new_account_per_ip_per_day', $r->json('quotas'));
        $this->assertSame(30, $r->json('quotas.chat_per_month'));
        $this->assertSame(10, $r->json('quotas.chat_per_day'));
    }

    public function test_tashkent_quota_period_boundary(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-31 18:59:59', 'UTC'));
        $this->assertSame('2026-12', QuotaPeriod::period());
        $this->assertSame('2026-12-31', QuotaPeriod::today());
        $this->assertSame('2027-01-01T00:00:00+05:00', QuotaPeriod::resetsAt());
        Carbon::setTestNow(Carbon::parse('2026-12-31 19:00:00', 'UTC')); // = 2027-01-01 00:00 Tashkent
        $this->assertSame('2027-01', QuotaPeriod::period());
        $this->assertSame('2027-01-01', QuotaPeriod::today());
        $this->assertSame('2027-02-01T00:00:00+05:00', QuotaPeriod::resetsAt());
        $this->assertSame('2027-01-02T00:00:00+05:00', QuotaPeriod::dayResetsAt());
        Carbon::setTestNow();
    }
}
