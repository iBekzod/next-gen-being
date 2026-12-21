<?php

namespace Tests\Feature\ProfileM2;

use App\Domain\Profile\Export\ExportRenderException;
use App\Domain\Profile\Export\FakePdfRenderer;
use App\Domain\Profile\Export\PdfRenderer;
use App\Domain\Profile\Jobs\RenderExportJob;
use App\Domain\Profile\Models\Export;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Services\AppConfigService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

class ExportsApiTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    private User $user;
    private array $h;
    private string $pid;
    private int $n = 0;
    private FakePdfRenderer $pdf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        Storage::fake('local');
        config(['profile.storage_disk' => 'local', 'profile.rate_limits.export_per_hour' => 6, 'profile.rate_limits.chat_per_minute' => 1000]);
        $this->pdf = new FakePdfRenderer();
        $this->app->instance(PdfRenderer::class, $this->pdf);
        $c = app(AppConfigService::class);
        $c->set('ai', ['enabled' => true, 'daily_calls_limit' => 1000]);
        $c->set('quotas', ['chat_per_day' => 500, 'chat_per_month' => 500]);
        $this->user = User::factory()->create(['created_at' => now()->subDays(3)]);
        $this->h = $this->bearer($this->user);
        $this->pid = $this->api('POST', '/profiles', ['slug' => 'exp-'.Str::lower(Str::random(6))], $this->h)->json('data.id');
        $this->api('POST', "/profiles/{$this->pid}/messages", ['text' => "name: Ali Valiyev\nskill: PHP"], $this->h + ['Idempotency-Key' => 'seed'])->assertOk();
    }

    private function export(array $body = [], ?string $key = null, ?array $h = null, ?string $pid = null)
    {
        return $this->api('POST', '/profiles/'.($pid ?? $this->pid).'/exports', $body, ($h ?? $this->h) + ['Idempotency-Key' => $key ?? 'e-'.(++$this->n)]);
    }

    public function test_create_renders_and_a_signed_url_downloads_the_pdf(): void
    {
        $r = $this->export(['format' => 'pdf', 'paper' => 'a4', 'lang' => 'en'])->assertStatus(202);
        $id = $r->json('data.export.id');
        // sync queue in tests: the job already ran
        $g = $this->api('GET', "/exports/$id", [], $this->h)->assertOk();
        $g->assertJsonPath('data.export.status', 'ready')->assertJsonPath('data.export.format', 'pdf')->assertJsonPath('data.export.paper', 'a4');
        $this->assertGreaterThan(10, $g->json('data.export.size'));
        $this->assertNotNull($g->json('data.export.expires_at'));
        $url = $g->json('data.export.url');
        $this->assertStringContainsString('signature=', $url);
        $dl = $this->get($url)->assertOk();
        $this->assertSame('application/pdf', $dl->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $dl->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.pdf', $dl->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $dl->streamedContent());
        $this->assertStringContainsString('Ali Valiyev', $this->pdf->htmls[0]);
        $this->assertStringContainsString('lang="en"', $this->pdf->htmls[0]);
    }

    public function test_download_needs_a_valid_signature_and_expires_with_the_link(): void
    {
        $id = $this->export()->json('data.export.id');
        $url = $this->api('GET', "/exports/$id", [], $this->h)->json('data.export.url');
        $this->get(preg_replace('/signature=[^&]+/', 'signature=bad', $url))->assertStatus(403);
        $this->get(strtok($url, '?'))->assertStatus(403);
        $this->travel(16)->minutes();
        $this->get($url)->assertStatus(403);
    }

    public function test_validation_defaults_and_unknown_profile(): void
    {
        $this->export(['format' => 'docx'])->assertStatus(422)->assertJsonPath('field', 'format');
        $this->export(['paper' => 'a3'])->assertStatus(422)->assertJsonPath('field', 'paper');
        $this->export(['lang' => 'de'])->assertStatus(422)->assertJsonPath('field', 'lang');
        $r = $this->export([])->assertStatus(202);
        $e = Export::findOrFail($r->json('data.export.id'));
        $this->assertSame(['pdf', 'a4'], [$e->format, $e->paper]);
        $this->assertSame('uz', $e->lang, 'lang defaults to the profile language (uz when unset)');
        $this->export([], null, $this->bearer(User::factory()->create()))->assertNotFound();
        $this->api('POST', "/profiles/{$this->pid}/exports", [], $this->h)->assertStatus(400)->assertJsonPath('code', 'idempotency_key_required');
    }

    public function test_same_key_replays_and_same_content_hits_the_cache(): void
    {
        $a = $this->export(['format' => 'pdf-ats'], 'k1')->json('data.export.id');
        $b = $this->export(['format' => 'pdf-ats'], 'k1')->assertHeader('Idempotent-Replayed', 'true')->json('data.export.id');
        $this->assertSame($a, $b);
        $c = $this->export(['format' => 'pdf-ats'], 'k2')->json('data.export.id');
        $this->assertSame($a, $c, 'same (profile, version, format, paper, lang) reuses the ready file');
        $this->assertCount(1, $this->pdf->htmls);
        $d = $this->export(['format' => 'pdf-ats', 'paper' => 'letter'], 'k3')->json('data.export.id');
        $this->assertNotSame($a, $d);
        $this->assertSame(2, Export::count());
        // a new profile version means a new file
        $this->api('POST', "/profiles/{$this->pid}/messages", ['text' => 'name: Ali V2'], $this->h + ['Idempotency-Key' => 'chg'])->assertOk();
        $e = $this->export(['format' => 'pdf-ats'], 'k4')->json('data.export.id');
        $this->assertNotSame($a, $e);
        $this->assertSame(2, Export::find($e)->profile_version);
    }

    public function test_expired_or_failed_exports_are_not_reused(): void
    {
        $a = $this->export([], 'x1')->json('data.export.id');
        Export::whereKey($a)->update(['expires_at' => now()->subMinute()]);
        $b = $this->export([], 'x2')->json('data.export.id');
        $this->assertNotSame($a, $b);
        $this->pdf->fail = new ExportRenderException('render_failed', 'boom');
        $c = $this->export(['paper' => 'letter'], 'x3')->json('data.export.id');
        $this->pdf->fail = null;
        $d = $this->export(['paper' => 'letter'], 'x4')->json('data.export.id');
        $this->assertNotSame($c, $d);
        $this->api('GET', "/exports/$d", [], $this->h)->assertJsonPath('data.export.status', 'ready');
    }

    public function test_renderer_failures_are_reported_without_a_url_and_the_file_is_not_kept(): void
    {
        $this->pdf->fail = new ExportRenderException('renderer_unavailable', 'no chrome');
        $id = $this->export()->assertStatus(202)->json('data.export.id');
        $g = $this->api('GET', "/exports/$id", [], $this->h)->assertOk();
        $g->assertJsonPath('data.export.status', 'failed')->assertJsonPath('data.export.error', 'renderer_unavailable');
        $this->assertNull($g->json('data.export.url'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ready_but_past_expiry_shows_expired_and_download_is_gone(): void
    {
        $id = $this->export()->json('data.export.id');
        $url = $this->api('GET', "/exports/$id", [], $this->h)->json('data.export.url');
        Export::whereKey($id)->update(['expires_at' => now()->subMinute()]);
        $this->api('GET', "/exports/$id", [], $this->h)->assertJsonPath('data.export.status', 'expired')->assertJsonPath('data.export.url', null);
        $this->get(\Illuminate\Support\Facades\URL::temporarySignedRoute('profile.exports.download', now()->addMinutes(5), ['export' => $id]))->assertNotFound();
    }

    public function test_exports_are_private_to_the_owner(): void
    {
        $id = $this->export()->json('data.export.id');
        $o = $this->bearer(User::factory()->create());
        $this->api('GET', "/exports/$id", [], $o)->assertNotFound();
        $this->api('GET', '/exports/'.Str::uuid(), [], $this->h)->assertNotFound();
    }

    public function test_rate_limit_is_six_per_hour_per_user(): void
    {
        RateLimiter::clear('pex|'.$this->user->id);
        foreach (range(1, 6) as $i) {
            $this->export([], "r$i")->assertStatus(202);
        }
        $this->export([], 'r7')->assertStatus(429);
    }

    public function test_job_is_queued_with_only_the_export_id(): void
    {
        Queue::fake();
        $r = $this->export();
        $r->assertStatus(202)->assertJsonPath('data.export.status', 'queued');
        Queue::assertPushed(RenderExportJob::class, fn ($j) => $j->exportId === $r->json('data.export.id'));
    }

    public function test_job_is_idempotent_and_ignores_unknown_ids(): void
    {
        $id = $this->export()->json('data.export.id');
        (new RenderExportJob($id))->handle(app(PdfRenderer::class), app(\Illuminate\Contracts\Filesystem\Factory::class));
        (new RenderExportJob((string) Str::uuid()))->handle(app(PdfRenderer::class), app(\Illuminate\Contracts\Filesystem\Factory::class));
        $this->assertCount(1, $this->pdf->htmls, 'a ready export is not rendered twice');
    }

    public function test_rendering_uses_the_snapshot_of_the_requested_version(): void
    {
        Queue::fake();
        $id = $this->export()->json('data.export.id'); // queued at version 1
        $this->api('POST', "/profiles/{$this->pid}/messages", ['text' => 'name: Later Name'], $this->h + ['Idempotency-Key' => 'later'])->assertOk();
        (new RenderExportJob($id))->handle(app(PdfRenderer::class), app(\Illuminate\Contracts\Filesystem\Factory::class));
        $this->assertStringContainsString('Ali Valiyev', $this->pdf->htmls[0]);
        $this->assertStringNotContainsString('Later Name', $this->pdf->htmls[0]);
    }

    public function test_ready_file_is_stored_privately_on_the_disk(): void
    {
        $id = $this->export()->json('data.export.id');
        $path = Export::find($id)->file_path;
        Storage::disk('local')->assertExists($path);
        $this->assertSame(1, DB::table('exports')->count());
    }
}
