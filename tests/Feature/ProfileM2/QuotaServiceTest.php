<?php

namespace Tests\Feature\ProfileM2;

use App\Domain\Profile\Models\QuotaReservation;
use App\Domain\Profile\Models\QuotaUsage;
use App\Domain\Profile\Services\AppConfigService;
use App\Domain\Profile\Services\QuotaService;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class QuotaServiceTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    private QuotaService $q;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        Carbon::setTestNow(Carbon::parse('2026-12-10 06:00:00', 'UTC'));
        $this->q = app(QuotaService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function limits(int $month = 30, int $day = 10, int $files = 5): void
    {
        app(AppConfigService::class)->set('quotas', ['chat_per_month' => $month, 'chat_per_day' => $day, 'files_per_month' => $files]);
    }

    private function usage(User $u, string $period = '2026-12'): QuotaUsage
    {
        return QuotaUsage::where('user_id', $u->id)->where('period', $period)->firstOrFail();
    }

    private function expectCode(string $code, callable $f): ProfileApiException
    {
        try {
            $f();
        } catch (ProfileApiException $e) {
            $this->assertSame($code, $e->errorCode);

            return $e;
        }
        $this->fail("expected $code");
    }

    public function test_reserve_increments_month_and_day_and_creates_a_reserved_row(): void
    {
        $u = User::factory()->create();
        $r = $this->q->reserve($u, 'chat', (string) \Illuminate\Support\Str::uuid(), 2);
        $this->assertSame('reserved', $r->status);
        $this->assertSame('2026-12', $r->period);
        $this->assertSame('2026-12-10', $r->day->toDateString());
        $this->assertEqualsWithDelta(now()->addMinutes(2)->timestamp, $r->expires_at->timestamp, 2);
        $us = $this->usage($u);
        $this->assertSame([1, 1], [$us->chat_count, $us->chat_day_count]);
    }

    public function test_month_limit_30_ok_31st_is_quota_exceeded_and_leaves_nothing_behind(): void
    {
        $this->limits(month: 30, day: 100);
        $u = User::factory()->create();
        for ($i = 0; $i < 30; $i++) {
            $this->q->reserve($u, 'chat');
        }
        $e = $this->expectCode('quota_exceeded', fn () => $this->q->reserve($u, 'chat'));
        $this->assertSame(429, $e->status);
        $this->assertSame('chat', $e->extra['scope']);
        $this->assertSame(30, $e->extra['limit']);
        $this->assertSame('2027-01-01T00:00:00+05:00', $e->extra['resets_at']);
        $this->assertSame(30, QuotaReservation::where('user_id', $u->id)->count(), 'rejected attempt must not leave a reservation');
        $this->assertSame(30, $this->usage($u)->chat_count);
    }

    public function test_daily_limit_hits_first_and_resets_the_next_tashkent_day(): void
    {
        $this->limits(month: 30, day: 3);
        $u = User::factory()->create();
        for ($i = 0; $i < 3; $i++) {
            $this->q->reserve($u, 'chat');
        }
        $e = $this->expectCode('daily_limit', fn () => $this->q->reserve($u, 'chat'));
        $this->assertSame('chat_day', $e->extra['scope']);
        $this->assertSame(3, $e->extra['limit']);
        $this->assertSame('2026-12-11T00:00:00+05:00', $e->extra['resets_at']);

        Carbon::setTestNow(Carbon::parse('2026-12-10 19:00:00', 'UTC')); // 2026-12-11 00:00 Tashkent
        $r = $this->q->reserve($u, 'chat');
        $us = $this->usage($u);
        $this->assertSame([4, 1], [$us->chat_count, $us->chat_day_count], 'day rollover restarts the day counter at 1');
        $this->assertSame('2026-12-11', $r->day->toDateString());
    }

    public function test_new_month_in_tashkent_uses_a_fresh_usage_row(): void
    {
        $this->limits(month: 1, day: 10);
        $u = User::factory()->create();
        $this->q->reserve($u, 'chat');
        $this->expectCode('quota_exceeded', fn () => $this->q->reserve($u, 'chat'));
        Carbon::setTestNow(Carbon::parse('2026-12-31 19:00:00', 'UTC')); // 2027-01-01 Tashkent
        $this->q->reserve($u, 'chat');
        $this->assertSame(1, $this->usage($u, '2027-01')->chat_count);
        $this->assertSame(1, $this->usage($u, '2026-12')->chat_count);
    }

    public function test_two_requests_for_the_last_unit_only_one_wins(): void
    {
        $this->limits(month: 5, day: 10);
        $u = User::factory()->create();
        for ($i = 0; $i < 4; $i++) {
            $this->q->reserve($u, 'chat');
        }
        $wins = 0;
        foreach ([1, 2] as $_) {
            try {
                $this->q->reserve($u, 'chat');
                $wins++;
            } catch (ProfileApiException) {
            }
        }
        $this->assertSame(1, $wins);
        $this->assertSame(5, $this->usage($u)->chat_count);
    }

    public function test_release_refunds_month_and_day_and_is_idempotent(): void
    {
        $u = User::factory()->create();
        $r = $this->q->reserve($u, 'chat');
        $this->assertTrue($this->q->release($r));
        $this->assertFalse($this->q->release($r), 'second release must not refund twice');
        $us = $this->usage($u);
        $this->assertSame([0, 0], [$us->chat_count, $us->chat_day_count]);
        $this->assertSame('released', $r->fresh()->status);
    }

    public function test_release_refunds_the_period_and_day_of_the_reservation_not_the_current_ones(): void
    {
        $u = User::factory()->create();
        $r = $this->q->reserve($u, 'chat');            // 2026-12
        Carbon::setTestNow(Carbon::parse('2026-12-31 19:00:00', 'UTC'));
        $this->q->reserve($u, 'chat');                 // 2027-01
        $this->q->release($r);                         // refund must go to 2026-12
        $this->assertSame(0, $this->usage($u, '2026-12')->chat_count);
        $this->assertSame(1, $this->usage($u, '2027-01')->chat_count);
        $this->assertSame(1, $this->usage($u, '2027-01')->chat_day_count);
    }

    public function test_commit_keeps_the_charge_and_blocks_a_later_release(): void
    {
        $u = User::factory()->create();
        $r = $this->q->reserve($u, 'chat');
        $this->assertTrue($this->q->commit($r));
        $this->assertFalse($this->q->release($r));
        $this->assertSame(1, $this->usage($u)->chat_count);
        $this->assertSame('committed', $r->fresh()->status);
    }

    public function test_file_quota_is_separate_reserve_and_refund_sql(): void
    {
        $this->limits(files: 2);
        $u = User::factory()->create();
        $a = $this->q->reserve($u, 'files');
        $this->q->reserve($u, 'files');
        $us = $this->usage($u);
        $this->assertSame([0, 2], [$us->chat_count, $us->file_count], 'files do not touch the chat counters');
        $e = $this->expectCode('quota_exceeded', fn () => $this->q->reserve($u, 'files'));
        $this->assertSame('files', $e->extra['scope']);
        $this->assertSame(2, $this->usage($u)->file_count);

        $this->assertTrue($this->q->release($a));       // refund
        $us = $this->usage($u);
        $this->assertSame([0, 1], [$us->chat_count, $us->file_count]);
        $this->assertSame(0, DB::table('quota_usage')->where('user_id', $u->id)->where('file_count', '<', 0)->count());
        $this->q->release(QuotaReservation::where('user_id', $u->id)->where('status', 'reserved')->first());
        $this->assertSame(0, $this->usage($u)->file_count);
        // never below zero even if released rows were replayed
        DB::table('quota_usage')->where('user_id', $u->id)->update(['file_count' => 0]);
        $this->assertFalse($this->q->release($a));
        $this->assertSame(0, $this->usage($u)->file_count);
    }

    public function test_snapshot_shape_for_get_quota(): void
    {
        $this->limits(month: 30, day: 10, files: 5);
        $u = User::factory()->create();
        $this->assertSame(0, $this->q->snapshot($u)['chat']['used']);
        $this->q->reserve($u, 'chat');
        $this->q->reserve($u, 'chat');
        $this->q->reserve($u, 'files');
        $s = $this->q->snapshot($u);
        $this->assertSame(['used' => 2, 'limit' => 30, 'remaining' => 28], $s['chat']);
        $this->assertSame(['used' => 1, 'limit' => 5, 'remaining' => 4], $s['files']);
        $this->assertSame(['used' => 2, 'limit' => 10], $s['chat_day']);
        $this->assertSame('2026-12', $s['period']);
        $this->assertSame('2027-01-01T00:00:00+05:00', $s['resets_at']);
    }

    public function test_chat_day_used_is_zero_on_a_new_day(): void
    {
        $u = User::factory()->create();
        $this->q->reserve($u, 'chat');
        Carbon::setTestNow(Carbon::parse('2026-12-10 19:00:00', 'UTC'));
        $this->assertSame(0, $this->q->snapshot($u)['chat_day']['used']);
        $this->assertSame(1, $this->q->snapshot($u)['chat']['used']);
    }
}
