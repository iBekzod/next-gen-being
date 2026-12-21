<?php

namespace Tests\Feature\ProfileM2;

use App\Domain\Profile\Ai\FakeProvider;
use App\Domain\Profile\Export\FakePdfRenderer;
use App\Domain\Profile\Export\PdfRenderer;
use App\Domain\Profile\Jobs\PurgeEdgeCacheJob;
use App\Domain\Profile\Models\Export;
use App\Domain\Profile\Services\AppConfigService;
use App\Domain\Profile\Services\EdgePurge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class ProfileSettingsApiTest extends TestCase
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
        Storage::fake('local');
        config(['profile.storage_disk' => 'local', 'profile.rate_limits.chat_per_minute' => 1000, 'profile.rate_limits.export_per_hour' => 100,
            'profile.templates' => ['plain' => ['status' => 'active', 'version' => 1], 'it-min' => ['status' => 'active', 'version' => 1], 'old' => ['status' => 'hidden']]]);
        $this->app->instance(PdfRenderer::class, new FakePdfRenderer());
        app(FakeProvider::class)->calls = [];
        $c = app(AppConfigService::class);
        $c->set('ai', ['enabled' => true, 'daily_calls_limit' => 1000]);
        $c->set('quotas', ['chat_per_day' => 500, 'chat_per_month' => 500]);
        $this->user = User::factory()->create(['created_at' => now()->subDays(3)]);
        $this->h = $this->bearer($this->user);
        $this->pid = $this->api('POST', '/profiles', ['slug' => 'set-'.Str::lower(Str::random(6))], $this->h)->json('data.id');
    }

    private function k(): array
    {
        return $this->h + ['Idempotency-Key' => 'k-'.(++$this->n)];
    }

    private function putS(string $what, array $body, ?array $h = null, ?string $pid = null)
    {
        return $this->api('PUT', '/profiles/'.($pid ?? $this->pid).'/'.$what, $body, $h ?? $this->k());
    }

    private function say(string $t)
    {
        return $this->api('POST', "/profiles/{$this->pid}/messages", ['text' => $t], $this->k());
    }

    private function theme(): array
    {
        return json_decode((string) DB::table('profiles')->where('id', $this->pid)->value('theme_json'), true) ?: [];
    }

    private function version(): int
    {
        return (int) DB::table('profiles')->where('id', $this->pid)->value('version');
    }

    // ---- template ------------------------------------------------------------------------------------------------

    public function test_put_template_writes_theme_bumps_the_version_once_and_snapshots(): void
    {
        $r = $this->putS('template', ['template' => 'it-min'])->assertOk();
        $r->assertJsonPath('data.profile.theme.template', 'it-min')->assertJsonPath('data.profile.version', 1);
        $this->assertSame('it-min', $this->theme()['template']);
        $this->assertSame(['manual', 'template'], DB::table('profile_versions')->where('profile_id', $this->pid)->orderBy('version')->pluck('reason')->all());
        $this->putS('template', ['template' => 'it-min'])->assertOk()->assertJsonPath('data.profile.version', 1); // no change = no version
        $this->assertSame(1, $this->version());
        $this->api('GET', "/profiles/{$this->pid}", [], $this->h)->assertJsonPath('data.template', 'it-min');
    }

    public function test_put_template_rejects_unknown_and_hidden_ids_and_a_stale_base_version(): void
    {
        $this->putS('template', ['template' => 'nope'])->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->putS('template', ['template' => 'old'])->assertStatus(422);
        $this->putS('template', [])->assertStatus(422);
        $this->putS('template', ['template' => 'it-min', 'base_version' => 5])->assertStatus(409)->assertJsonPath('code', 'version_conflict')->assertJsonPath('current_version', 0);
        $this->assertSame(0, $this->version());
    }

    public function test_put_template_is_idempotent_and_owner_only(): void
    {
        $h = $this->k();
        $a = $this->putS('template', ['template' => 'it-min'], $h)->assertOk();
        $b = $this->putS('template', ['template' => 'it-min'], $h)->assertOk();
        $this->assertSame($a->json('data.profile.version'), $b->json('data.profile.version'));
        $this->assertSame(1, $this->version());
        $this->putS('template', ['template' => 'it-min'], $this->h)->assertStatus(400); // no key
        $other = $this->bearer(User::factory()->create(['created_at' => now()->subDays(3)]));
        $this->putS('template', ['template' => 'it-min'], $other + ['Idempotency-Key' => 'x1'])->assertStatus(404);
        $this->api('PUT', "/profiles/{$this->pid}/template", ['template' => 'it-min'], ['Idempotency-Key' => 'x2'])->assertStatus(401);
    }

    public function test_chat_template_change_cannot_be_undone_after_a_later_write_but_restore_works(): void
    {
        $this->say("name: Ali")->assertOk();                  // v1
        $this->say('template: it-min')->assertOk();           // v2: the AI may choose a template
        $this->assertSame('it-min', $this->theme()['template']);
        $mid = DB::table('profile_messages')->where('profile_id', $this->pid)->where('role', 'assistant')->whereNotNull('version_after')->orderByDesc('created_at')->value('id');
        $this->api('POST', "/profiles/{$this->pid}/messages/$mid/undo", [], $this->k())->assertOk(); // undo of the LAST patch works (v3)
        $this->assertArrayNotHasKey('template', array_filter($this->theme(), fn ($v) => $v !== null));
        $this->say('template: it-min')->assertOk();           // v4
        $v = $this->version();
        $this->putS('privacy', ['index_allowed' => true])->assertOk(); // a later write
        $mid = DB::table('profile_messages')->where('profile_id', $this->pid)->where('role', 'assistant')->whereNotNull('version_after')->orderByDesc('created_at')->value('id');
        $this->api('POST', "/profiles/{$this->pid}/messages/$mid/undo", [], $this->k())->assertStatus(409)->assertJsonPath('code', 'undo_stale');
        $this->api('POST', "/profiles/{$this->pid}/versions/1/restore", [], $this->k())->assertOk();
        $this->assertGreaterThan($v, $this->version());
    }

    // ---- privacy -------------------------------------------------------------------------------------------------

    public function test_put_privacy_validates_and_writes_theme_privacy_only(): void
    {
        $this->putS('privacy', [])->assertStatus(422);
        $this->putS('privacy', ['contact_visibility' => 'friends'])->assertStatus(422);
        $this->putS('privacy', ['index_allowed' => 'maybe'])->assertStatus(422);
        $this->putS('privacy', ['contact_visibility' => 'public'])->assertOk()->assertJsonPath('data.profile.theme.privacy.contact_visibility', 'public');
        $this->putS('privacy', ['index_allowed' => true])->assertOk();
        $t = $this->theme();
        $this->assertEquals(['contact_visibility' => 'public', 'index_allowed' => true], $t['privacy']);
        $this->assertSame(2, $this->version());
        $this->assertContains('privacy', DB::table('profile_versions')->where('profile_id', $this->pid)->pluck('reason')->all());
    }

    public function test_contact_visibility_null_in_storage_is_treated_as_hidden(): void
    {
        DB::table('profiles')->where('id', $this->pid)->update(['theme_json' => json_encode(['privacy' => ['contact_visibility' => null, 'index_allowed' => 'true']])]);
        $this->api('GET', "/profiles/{$this->pid}", [], $this->h)->assertJsonPath('data.theme.privacy', ['contact_visibility' => 'hidden', 'index_allowed' => false]);
    }

    public function test_ai_cannot_change_privacy_in_chat(): void
    {
        $before = $this->theme();
        $bad = fn () => new \App\Domain\Profile\Ai\ChatOutput('ok', [], [['op' => 'set', 'section' => 'design', 'index' => null, 'value' => ['privacy' => ['contact_visibility' => 'public']]]], 'fake', 1, 1);
        app(FakeProvider::class)->push($bad())->push($bad());
        $this->say('make my contacts public')->assertStatus(502)->assertJsonPath('code', 'ai_bad_output');
        $this->assertSame($before['privacy'] ?? null, $this->theme()['privacy'] ?? null);
        $this->assertSame(0, $this->version());
    }

    public function test_hiding_contacts_expires_ready_exports_that_carry_them(): void
    {
        DB::table('profiles')->where('id', $this->pid)->update(['data_json' => json_encode(['name' => 'Ali', 'contacts' => ['email' => 'a@example.test']])]);
        $this->putS('privacy', ['contact_visibility' => 'public'])->assertOk();
        $e = $this->api('POST', "/profiles/{$this->pid}/exports", [], $this->k())->assertStatus(202)->json('data.export.id');
        $this->assertTrue((bool) Export::find($e)->show_contacts);
        $this->assertSame('ready', Export::find($e)->status);
        $this->putS('privacy', ['contact_visibility' => 'hidden'])->assertOk();
        $this->assertTrue(Export::find($e)->expires_at->isPast());
        $this->api('GET', "/exports/$e", [], $this->h)->assertOk();
        $url = $this->api('GET', "/exports/$e", [], $this->h)->json('data.export.download_url');
        $this->assertNull($url);
    }

    public function test_a_queued_export_re_checks_privacy_at_render_time(): void
    {
        Queue::fake();
        DB::table('profiles')->where('id', $this->pid)->update(['data_json' => json_encode(['name' => 'Ali', 'contacts' => ['email' => 'a@example.test']])]);
        $this->putS('privacy', ['contact_visibility' => 'public'])->assertOk();
        $e = $this->api('POST', "/profiles/{$this->pid}/exports", [], $this->k())->json('data.export.id');
        $this->assertSame('queued', Export::find($e)->status);
        $this->putS('privacy', ['contact_visibility' => 'hidden'])->assertOk();
        $pdf = new FakePdfRenderer();
        app(\App\Domain\Profile\Services\ExportService::class)->render($e, $pdf, app(\Illuminate\Contracts\Filesystem\Factory::class));
        $this->assertStringNotContainsString('a@example.test', $pdf->htmls[0]);
        $this->assertFalse((bool) Export::find($e)->show_contacts);
    }

    public function test_restore_and_undo_keep_the_current_privacy_and_write_it_into_the_new_version_row(): void
    {
        $this->say('name: Ali')->assertOk();                          // v1 (privacy hidden in its snapshot)
        $this->putS('privacy', ['contact_visibility' => 'public'])->assertOk(); // v2
        $this->api('POST', "/profiles/{$this->pid}/versions/0/restore", [], $this->k())->assertOk(); // restore baseline: privacy was hidden then
        $this->assertSame('public', $this->theme()['privacy']['contact_visibility']);
        $row = DB::table('profile_versions')->where('profile_id', $this->pid)->where('version', $this->version())->first();
        $this->assertSame('restore', $row->reason);
        $this->assertSame('public', json_decode($row->theme_json, true)['privacy']['contact_visibility']);

        // undo: a patch made while privacy was hidden, privacy opened afterwards by a write that does NOT bump the patch's version_after... use a fresh profile
        $h2 = $this->bearer(User::factory()->create(['created_at' => now()->subDays(3)]));
        $pid = $this->api('POST', '/profiles', ['slug' => 'und-'.Str::lower(Str::random(6))], $h2 + ['Idempotency-Key' => 'u-p'])->json('data.id');
        $this->api('POST', "/profiles/$pid/messages", ['text' => 'name: Bo'], $h2 + ['Idempotency-Key' => 'u-m'])->assertOk();
        $mid = DB::table('profile_messages')->where('profile_id', $pid)->where('role', 'assistant')->value('id');
        DB::table('profiles')->where('id', $pid)->update(['theme_json' => json_encode(['privacy' => ['contact_visibility' => 'public', 'index_allowed' => false]])]); // same version: undo is still allowed
        $this->api('POST', "/profiles/$pid/messages/$mid/undo", [], $h2 + ['Idempotency-Key' => 'u-u'])->assertOk();
        $t = json_decode((string) DB::table('profiles')->where('id', $pid)->value('theme_json'), true);
        $this->assertSame('public', $t['privacy']['contact_visibility'], 'undo does not reset privacy');
        $v = DB::table('profile_versions')->where('profile_id', $pid)->where('reason', 'undo')->first();
        $this->assertSame('public', json_decode($v->theme_json, true)['privacy']['contact_visibility']);
    }

    // ---- publish -------------------------------------------------------------------------------------------------

    public function test_publish_and_unpublish(): void
    {
        $this->api('POST', "/profiles/{$this->pid}/publish", [], $this->k())->assertStatus(422)->assertJsonPath('code', 'not_publishable');
        $this->say('name: Ali Valiyev')->assertOk();
        $r = $this->api('POST', "/profiles/{$this->pid}/publish", [], $this->k())->assertOk();
        $r->assertJsonPath('data.profile.status', 'published');
        $this->assertNotNull($r->json('data.profile.published_at'));
        $this->api('POST', "/profiles/{$this->pid}/publish", [], $this->k())->assertOk(); // already published: no-op
        $this->api('POST', "/profiles/{$this->pid}/unpublish", [], $this->k())->assertOk()->assertJsonPath('data.profile.status', 'draft');
        $this->api('POST', "/profiles/{$this->pid}/unpublish", [], $this->k())->assertOk();
        DB::table('profiles')->where('id', $this->pid)->update(['status' => 'suspended']);
        $this->api('POST', "/profiles/{$this->pid}/publish", [], $this->k())->assertStatus(403)->assertJsonPath('code', 'profile_suspended');
    }

    // ---- purge ---------------------------------------------------------------------------------------------------

    public function test_purge_is_dispatched_after_commit_for_every_page_changing_write(): void
    {
        Queue::fake();
        $this->say('name: Ali')->assertOk();
        $this->putS('template', ['template' => 'it-min'])->assertOk();
        $this->putS('privacy', ['index_allowed' => true])->assertOk();
        $this->api('POST', "/profiles/{$this->pid}/publish", [], $this->k())->assertOk();
        $this->api('POST', "/profiles/{$this->pid}/unpublish", [], $this->k())->assertOk();
        $this->putS('template', ['template' => 'it-min'])->assertOk(); // unchanged: nothing to purge
        Queue::assertPushed(PurgeEdgeCacheJob::class, 4);
        $this->api('POST', "/profiles/{$this->pid}/versions/1/restore", [], $this->k())->assertOk();
        Queue::assertPushed(PurgeEdgeCacheJob::class, 5);
        $j = new PurgeEdgeCacheJob($this->pid, ['a']);
        $this->assertTrue($j->afterCommit);
    }

    public function test_purge_job_forgets_site_keys_and_calls_the_edge_only_with_a_token(): void
    {
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);
        Cache::put('site:abc', 'x');
        Cache::put('site-keys:'.$this->pid, ['site:abc']);
        (new PurgeEdgeCacheJob($this->pid, ['ali']))->handle(app(EdgePurge::class));
        $this->assertNull(Cache::get('site:abc'));
        $this->assertNull(Cache::get('site-keys:'.$this->pid));
        Http::assertNothingSent(); // no token: no-op

        config(['profile.edge.token' => 't-secret', 'profile.edge.zone_id' => 'z1']);
        (new PurgeEdgeCacheJob($this->pid, ['ali', 'ali']))->handle(app(EdgePurge::class));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/zones/z1/purge_cache') && $r['files'] === ['https://profile.nextgenbeing.com/ali']);
    }

    public function test_purge_job_failure_logs_a_warning_without_secrets(): void
    {
        config(['profile.edge.token' => 't-secret', 'profile.edge.zone_id' => 'z1']);
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => false, 'errors' => [['message' => 'token t-secret']]], 403)]);
        Log::spy();
        try {
            (new PurgeEdgeCacheJob($this->pid, ['ali']))->handle(app(EdgePurge::class));
            $this->fail('must throw');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('t-secret', $e->getMessage());
            (new PurgeEdgeCacheJob($this->pid, ['ali']))->failed($e);
        }
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m, $c) => $m === 'profile edge purge failed' && ! str_contains(json_encode($c), 't-secret'));
    }

    // ---- migration -----------------------------------------------------------------------------------------------

    public function test_profiles_no_longer_have_the_old_columns(): void
    {
        foreach (['template', 'contact_visibility', 'index_allowed'] as $c) {
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('profiles', $c), $c);
        }
    }
}
