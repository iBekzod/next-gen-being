<?php

namespace Tests\Feature\ProfileM2;

use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\QuotaReservation;
use App\Domain\Profile\Services\QuotaService;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class SweepPruneePurgeTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    private User $u;
    private string $pid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        Storage::fake('local');
        $this->u = User::factory()->create();
        $this->pid = $this->api('POST', '/profiles', ['slug' => 'sweep-'.Str::lower(Str::random(5))], $this->bearer($this->u))->json('data.id');
    }

    private function job(string $kind, string $status, array $o = []): AiJob
    {
        return AiJob::create($o + ['profile_id' => $this->pid, 'user_id' => $this->u->id, 'kind' => $kind, 'status' => $status, 'started_at' => now()]);
    }

    private function reserve(string $scope, AiJob $job, int $expiredMinutesAgo = 1): QuotaReservation
    {
        $r = app(QuotaService::class)->reserve($this->u, $scope, $job->id, 2);
        $r->update(['expires_at' => now()->subMinutes($expiredMinutesAgo)]);

        return $r;
    }

    private function usage(): object
    {
        return DB::table('quota_usage')->where('user_id', $this->u->id)->first();
    }

    public function test_sweeper_fails_stale_chat_jobs_then_releases_their_reservations(): void
    {
        $stale = $this->job('chat', 'running', ['started_at' => now()->subSeconds(100)]);
        $res = $this->reserve('chat', $stale);
        Artisan::call('profile:sweep-reservations');
        $stale->refresh();
        $this->assertSame(['failed', 'stale'], [$stale->status, $stale->error_code]);
        $this->assertNotNull($stale->finished_at);
        $this->assertSame('released', $res->fresh()->status);
        $this->assertSame(0, $this->usage()->chat_count);
    }

    public function test_sweeper_leaves_a_fresh_running_chat_job_and_unexpired_or_committed_reservations(): void
    {
        $fresh = $this->job('chat', 'running', ['started_at' => now()->subSeconds(60)]);
        $r1 = $this->reserve('chat', $fresh, expiredMinutesAgo: -1); // not expired yet
        $done = $this->job('chat', 'done', ['finished_at' => now()]);
        $r2 = $this->reserve('chat', $done);
        app(QuotaService::class)->commit($r2);
        Artisan::call('profile:sweep-reservations');
        $this->assertSame('running', $fresh->fresh()->status);
        $this->assertSame('reserved', $r1->fresh()->status);
        $this->assertSame('committed', $r2->fresh()->status);
        $this->assertSame(2, $this->usage()->chat_count);
    }

    public function test_cv_reservation_of_an_active_job_is_extended_not_released_until_30_minutes(): void
    {
        $cv = $this->job('cv', 'analyzing', ['created_at' => now()->subMinutes(10)]);
        $res = $this->reserve('files', $cv);
        Artisan::call('profile:sweep-reservations');
        $this->assertSame('reserved', $res->fresh()->status);
        $this->assertTrue($res->fresh()->expires_at->isFuture(), 'extended');
        $this->assertSame('analyzing', $cv->fresh()->status);
        $this->assertSame(1, $this->usage()->file_count);

        AiJob::whereKey($cv->id)->update(['created_at' => now()->subMinutes(31)]);
        QuotaReservation::whereKey($res->id)->update(['expires_at' => now()->subMinute()]);
        Artisan::call('profile:sweep-reservations');
        $this->assertSame(['failed', 'stale'], [$cv->fresh()->status, $cv->fresh()->error_code]);
        $this->assertNotNull($cv->fresh()->finished_at);
        $this->assertSame('released', $res->fresh()->status);
        $this->assertSame(0, $this->usage()->file_count, 'file quota refunded');
    }

    public function test_stale_cv_job_also_fails_its_pending_message_and_removes_a_leftover_original(): void
    {
        Storage::disk('local')->put('profile-cv/x/leftover', 'bytes');
        $mid = (string) Str::uuid();
        DB::table('profile_messages')->insert(['id' => $mid, 'profile_id' => $this->pid, 'role' => 'user', 'kind' => 'file', 'status' => 'pending', 'created_at' => now()->subMinutes(40)]);
        $cv = $this->job('cv', 'queued', ['created_at' => now()->subMinutes(40), 'message_id' => $mid]);
        DB::table('profile_assets')->insert(['id' => $cv->id, 'profile_id' => $this->pid, 'type' => 'cv', 'status' => 'uploaded', 'storage_path' => 'profile-cv/x/leftover', 'created_at' => now(), 'updated_at' => now()]);
        $other = (string) Str::uuid();
        DB::table('profile_messages')->insert(['id' => $other, 'profile_id' => $this->pid, 'role' => 'user', 'kind' => 'file', 'status' => 'pending', 'created_at' => now()]);
        Artisan::call('profile:sweep-reservations');
        $this->assertSame('failed', $cv->fresh()->status);
        $this->assertSame('failed', DB::table('profile_messages')->where('id', $mid)->value('status'));
        $this->assertSame('pending', DB::table('profile_messages')->where('id', $other)->value('status'), 'unrelated pending message untouched');
        Storage::disk('local')->assertMissing('profile-cv/x/leftover');
        $this->assertSame('deleted', DB::table('profile_assets')->where('id', $cv->id)->value('status'));
    }

    public function test_cv_reservation_of_a_terminal_job_is_released(): void
    {
        $cv = $this->job('cv', 'failed', ['finished_at' => now()]);
        $res = $this->reserve('files', $cv);
        Artisan::call('profile:sweep-reservations');
        $this->assertSame('released', $res->fresh()->status);
        $this->assertSame(0, $this->usage()->file_count);
    }

    public function test_command_is_scheduled_every_five_minutes(): void
    {
        $e = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'profile:sweep-reservations'));
        $this->assertNotNull($e);
        $this->assertSame('*/5 * * * *', $e->expression);
    }

    public function test_prune_clears_encrypted_cv_text_deletes_expired_files_and_old_failed_messages(): void
    {
        Queue::fake();
        $old = $this->job('cv', 'done', ['finished_at' => now()->subHours(25), 'input_encrypted' => Crypt::encryptString('CV TEXT')]);
        $stuck = $this->job('cv', 'analyzing', ['created_at' => now()->subHours(25), 'input_encrypted' => Crypt::encryptString('CV TEXT 2')]);
        $recent = $this->job('cv', 'done', ['finished_at' => now()->subHour(), 'input_encrypted' => Crypt::encryptString('CV TEXT 3')]);
        AiJob::whereKey($stuck->id)->update(['created_at' => now()->subHours(25)]);

        Storage::disk('local')->put('profile-cv/x/a', 'bytes');
        Storage::disk('local')->put('exports/x/a.pdf', 'pdf');
        $aid = (string) Str::uuid();
        DB::table('profile_assets')->insert(['id' => $aid, 'profile_id' => $this->pid, 'type' => 'cv', 'status' => 'extracting', 'storage_path' => 'profile-cv/x/a', 'expires_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);
        $eid = (string) Str::uuid();
        DB::table('exports')->insert(['id' => $eid, 'profile_id' => $this->pid, 'user_id' => $this->u->id, 'format' => 'pdf', 'paper' => 'a4', 'profile_version' => 1, 'status' => 'ready', 'file_path' => 'exports/x/a.pdf', 'expires_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('profile_messages')->insert([
            ['id' => (string) Str::uuid(), 'profile_id' => $this->pid, 'role' => 'user', 'kind' => 'file', 'status' => 'failed', 'created_at' => now()->subHours(25)],
            ['id' => (string) Str::uuid(), 'profile_id' => $this->pid, 'role' => 'user', 'kind' => 'file', 'status' => 'failed', 'created_at' => now()->subHour()],
        ]);

        Artisan::call('profile:prune');

        $this->assertNull($old->fresh()->input_encrypted);
        $this->assertNull($stuck->fresh()->input_encrypted);
        $this->assertNotNull($recent->fresh()->input_encrypted);
        Storage::disk('local')->assertMissing('profile-cv/x/a');
        Storage::disk('local')->assertMissing('exports/x/a.pdf');
        $this->assertSame(['deleted', null], [DB::table('profile_assets')->where('id', $aid)->value('status'), DB::table('profile_assets')->where('id', $aid)->value('storage_path')]);
        $this->assertSame('expired', DB::table('exports')->where('id', $eid)->value('status'));
        $this->assertSame(1, DB::table('profile_messages')->where('status', 'failed')->count());
    }

    /** @return array{0:User,1:string,2:array} every M2 table filled for the user */
    private function fillEverything(User $u, string $pid): void
    {
        $j = fn ($k, $s) => AiJob::create(['profile_id' => $pid, 'user_id' => $u->id, 'kind' => $k, 'status' => $s, 'finished_at' => now()]);
        $job = $j('chat', 'done');
        $j('cv', 'failed');
        $mid = (string) Str::uuid();
        DB::table('profile_messages')->insert(['id' => $mid, 'profile_id' => $pid, 'role' => 'user', 'kind' => 'text', 'status' => 'done', 'content' => 'private', 'created_at' => now()]);
        DB::table('profile_versions')->insert(['profile_id' => $pid, 'version' => 1, 'data_json' => '{}', 'reason' => 'chat', 'created_at' => now()]);
        Storage::disk('local')->put("profile-cv/$pid/f1", 'cv');
        Storage::disk('local')->put("profile-cv/$pid/avatar", 'img');
        Storage::disk('local')->put("exports/$pid/e.pdf", 'pdf');
        DB::table('profile_assets')->insert(['id' => (string) Str::uuid(), 'profile_id' => $pid, 'type' => 'cv', 'status' => 'extracted', 'storage_path' => "profile-cv/$pid/f1", 'created_at' => now(), 'updated_at' => now()]);
        DB::table('profile_assets')->insert(['id' => (string) Str::uuid(), 'profile_id' => $pid, 'type' => 'avatar', 'status' => 'uploaded', 'storage_path' => "profile-cv/$pid/avatar", 'created_at' => now(), 'updated_at' => now()]);
        DB::table('exports')->insert(['id' => (string) Str::uuid(), 'profile_id' => $pid, 'user_id' => $u->id, 'format' => 'pdf', 'paper' => 'a4', 'profile_version' => 1, 'status' => 'ready', 'file_path' => "exports/$pid/e.pdf", 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        app(QuotaService::class)->reserve($u, 'chat', $job->id);
        app(QuotaService::class)->reserve($u, 'files');
    }

    private function tables(User $u, string $pid): array
    {
        return [
            'profile_messages' => DB::table('profile_messages')->where('profile_id', $pid)->count(),
            'profile_versions' => DB::table('profile_versions')->where('profile_id', $pid)->count(),
            'profile_assets' => DB::table('profile_assets')->where('profile_id', $pid)->count(),
            'ai_jobs' => DB::table('ai_jobs')->where('user_id', $u->id)->count(),
            'exports' => DB::table('exports')->where('user_id', $u->id)->count(),
            'quota_reservations' => DB::table('quota_reservations')->where('user_id', $u->id)->count(),
            'quota_usage' => DB::table('quota_usage')->where('user_id', $u->id)->count(),
        ];
    }

    public function test_purge_removes_all_user_traces_in_seven_tables_and_the_files(): void
    {
        Queue::fake();
        ProfileAccount::updateOrCreate(['user_id' => $this->u->id], ['created_via_app' => true]);
        $this->fillEverything($this->u, $this->pid);
        foreach ($this->tables($this->u, $this->pid) as $t => $n) {
            $this->assertGreaterThan(0, $n, "$t must be filled before the purge");
        }
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $this->bearer($this->u))->assertStatus(202);
        $this->travel(31)->days();
        Artisan::call('profile:prune');

        $this->assertNull(Profile::withTrashed()->find($this->pid));
        foreach ($this->tables($this->u, $this->pid) as $t => $n) {
            $this->assertSame(0, $n, "$t must be empty after purge");
        }
        $this->assertSame([], Storage::disk('local')->allFiles(), 'no file left on disk');
        $this->assertSame([], array_values(array_filter(Storage::disk('local')->allDirectories(), fn ($d) => str_contains($d, $this->pid))), 'per-profile folders gone too');
    }

    public function test_purge_of_a_blog_user_removes_profile_module_rows_but_keeps_the_user_row(): void
    {
        Queue::fake();
        ProfileAccount::updateOrCreate(['user_id' => $this->u->id], ['created_via_app' => false]); // pre-existing main-site user
        $this->fillEverything($this->u, $this->pid);
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $this->bearer($this->u))->assertStatus(202);
        $this->travel(31)->days();
        Artisan::call('profile:prune');

        foreach ($this->tables($this->u, $this->pid) as $t => $n) {
            $this->assertSame(0, $n, $t);
        }
        $this->assertNotNull(User::find($this->u->id), 'blog user survives');
        $this->assertTrue((bool) User::find($this->u->id)->is_active);
    }

    public function test_purge_does_not_touch_another_users_rows_or_files(): void
    {
        Queue::fake();
        $other = User::factory()->create();
        $opid = $this->api('POST', '/profiles', ['slug' => 'keeper-1'], $this->bearer($other))->json('data.id');
        $this->fillEverything($other, $opid);
        DB::table('exports')->where('user_id', $other->id)->update(['expires_at' => now()->addDays(90)]);
        ProfileAccount::updateOrCreate(['user_id' => $this->u->id], ['created_via_app' => true]);
        $this->fillEverything($this->u, $this->pid);
        $this->api('DELETE', '/me', ['confirm' => 'DELETE'], $this->bearer($this->u))->assertStatus(202);
        $this->travel(31)->days();
        Artisan::call('profile:prune');
        foreach ($this->tables($other, $opid) as $t => $n) {
            $this->assertGreaterThan(0, $n, "$t of the other user must survive");
        }
        Storage::disk('local')->assertExists("exports/$opid/e.pdf");
        Storage::disk('local')->assertMissing("exports/{$this->pid}/e.pdf");
    }
}
