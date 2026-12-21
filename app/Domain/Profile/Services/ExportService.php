<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Export\ExportHtml;
use App\Domain\Profile\Export\ExportRenderException;
use App\Domain\Profile\Export\PdfRenderer;
use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Jobs\RenderExportJob;
use App\Domain\Profile\Models\Export;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Contracts\Filesystem\Factory as Disks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ExportService
{
    public const TTL_HOURS = 24;
    public const LINK_MINUTES = 15;

    /** Same content (profile, version, format, paper, lang) while still alive = the same file. */
    public function request(Profile $profile, int $userId, string $format, string $paper, string $lang): Export
    {
        $export = DB::transaction(function () use ($profile, $userId, $format, $paper, $lang) {
            $cur = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $show = ProfileDoc::theme($cur->theme_json)['privacy']['contact_visibility'] === 'public';
            $hit = Export::where('profile_id', $cur->id)->where('profile_version', $cur->version)->where('format', $format)
                ->where('paper', $paper)->where('lang', $lang)->where('show_contacts', $show)
                ->where(fn ($q) => $q->where(fn ($r) => $r->where('status', 'ready')->where('expires_at', '>', now()))
                    ->orWhere(fn ($r) => $r->whereIn('status', ['queued', 'rendering'])->where('updated_at', '>', now()->subMinutes(ExportSweeper::STALE_MINUTES))))
                ->orderByDesc('created_at')->first();
            if ($hit) {
                return [$hit, false];
            }

            $key = 'export-render|'.$userId;
            $max = (int) config('profile.rate_limits.export_per_hour');
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ProfileApiException::make('rate_limited', 'Eksport limiti: soatiga '.$max.' ta.', 429, null, ['retry_after' => RateLimiter::availableIn($key)]);
            }
            RateLimiter::hit($key, 3600);

            return [Export::create(['profile_id' => $cur->id, 'user_id' => $userId, 'format' => $format, 'paper' => $paper, 'lang' => $lang, 'show_contacts' => $show,
                'profile_version' => $cur->version, 'status' => 'queued']), true];
        });
        [$row, $created] = $export;
        if ($created) {
            try {
                RenderExportJob::dispatch($row->id);
            } catch (\Throwable $e) {
                Export::whereKey($row->id)->update(['status' => 'failed', 'error_code' => 'queue_unavailable', 'updated_at' => now()]);
                throw ProfileApiException::make('provider_unavailable', 'Eksport hozir ishlamayapti. Birozdan keyin urinib ko\'ring.', 503);
            }
        }

        return Export::findOrFail($row->id);
    }

    public function render(string $exportId, PdfRenderer $renderer, Disks $disks): void
    {
        $claimed = Export::whereKey($exportId)->where('status', 'queued')->update(['status' => 'rendering', 'updated_at' => now()]);
        if (! $claimed) {
            return; // unknown, already rendered or running elsewhere
        }
        $e = Export::findOrFail($exportId);
        try {
            $p = Profile::withTrashed()->find($e->profile_id);
            $snap = $p ? $this->snapshot($p, (int) $e->profile_version) : null;
            if (! $snap) {
                throw new ExportRenderException('version_gone', 'snapshot is gone');
            }
            // a queued export re-checks the CURRENT privacy: contacts that were hidden after the request must not end up in the file
            $show = (bool) $e->show_contacts && $p && ProfileDoc::theme($p->theme_json)['privacy']['contact_visibility'] === 'public';
            $html = ExportHtml::render($snap['data'], $snap['theme'], (string) $e->lang, $e->format, $e->paper, $show);
            $pdf = $renderer->render($html);
            $path = 'profile-exports/'.$e->profile_id.'/'.$e->id.'.pdf';
            $disks->disk(config('profile.storage_disk'))->put($path, $pdf);
            Export::whereKey($e->id)->update(['status' => 'ready', 'show_contacts' => $show, 'file_path' => $path, 'size' => strlen($pdf), 'error_code' => null,
                'expires_at' => now()->addHours(self::TTL_HOURS), 'updated_at' => now()]);
        } catch (ExportRenderException $x) {
            $this->fail($e->id, $x->errorCode);
        } catch (\Throwable $x) {
            report($x);
            $this->fail($e->id, 'render_failed');
        }
    }

    /** UNCONDITIONAL: the render itself failed in THIS worker (renderer error, missing snapshot): the export is failed right now. */
    public function fail(string $id, string $code): void
    {
        Export::whereKey($id)->whereIn('status', ['queued', 'rendering'])->update(['status' => 'failed', 'error_code' => $code, 'updated_at' => now()]);
    }

    /**
     * For the queue's `failed()` hook (timeout / worker death / attempts exhausted). The job may have been re-delivered and
     * be rendering RIGHT NOW on another worker (its heartbeat = updated_at is fresh): that one must not be killed.
     * Fails the export only when it is still queued or its heartbeat is older than the claim window.
     */
    public function failFromQueue(string $id, string $code, ?int $heartbeatSeconds = null): bool
    {
        $window = now()->subSeconds($heartbeatSeconds ?? (int) config('profile.export.heartbeat_seconds', 100));

        return Export::whereKey($id)->where(fn ($q) => $q->where('status', 'queued')->orWhere(fn ($r) => $r->where('status', 'rendering')->where('updated_at', '<', $window)))
            ->update(['status' => 'failed', 'error_code' => $code, 'updated_at' => now()]) === 1;
    }

    /** @return null|array{data:array,theme:array} */
    private function snapshot(Profile $p, int $version): ?array
    {
        if ((int) $p->version === $version) {
            return ['data' => ProfileDoc::normalize($p->data_json), 'theme' => ProfileDoc::theme($p->theme_json)];
        }
        $v = DB::table('profile_versions')->where('profile_id', $p->id)->where('version', $version)->first();

        return $v ? ['data' => ProfileDoc::normalize(json_decode((string) $v->data_json, true)), 'theme' => ProfileDoc::theme(json_decode((string) $v->theme_json, true))] : null;
    }

    public function present(Export $e): array
    {
        $alive = $e->status === 'ready' && $e->expires_at && $e->expires_at->isFuture();
        $status = $e->status === 'ready' && ! $alive ? 'expired' : $e->status;

        return [
            'id' => $e->id, 'status' => $status, 'format' => $e->format, 'paper' => $e->paper, 'lang' => $e->lang, 'profile_version' => (int) $e->profile_version,
            'size' => $alive ? (int) $e->size : null,
            'expires_at' => $alive ? $e->expires_at->toIso8601String() : null,
            'url' => $alive ? URL::temporarySignedRoute('profile.exports.download', now()->addMinutes(self::LINK_MINUTES), ['export' => $e->id]) : null,
            'error' => $status === 'failed' ? $e->error_code : null,
        ];
    }

    public function filename(Export $e): string
    {
        $slug = Profile::withTrashed()->whereKey($e->profile_id)->value('slug') ?: 'profile';

        return Str::slug($slug).'-cv'.($e->format === 'pdf-ats' ? '-ats' : '').'.pdf';
    }
}
