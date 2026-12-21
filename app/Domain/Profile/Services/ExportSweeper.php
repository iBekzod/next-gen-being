<?php

namespace App\Domain\Profile\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Frequent housekeeping for exports: stuck jobs become failed, expired PDF files are deleted (not only by the daily prune). */
class ExportSweeper
{
    public const STALE_MINUTES = 5;

    /** @return array{failed:int,expired:int} */
    public function sweep(): array
    {
        $failed = DB::table('exports')->whereIn('status', ['queued', 'rendering'])->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => 'failed', 'error_code' => 'stale', 'updated_at' => now()]);
        $disk = Storage::disk(config('profile.storage_disk'));
        $expired = 0;
        DB::table('exports')->where('status', '!=', 'expired')->where('expires_at', '<', now())->orderBy('created_at')->each(function ($e) use ($disk, &$expired) {
            if ($e->file_path) {
                $disk->delete($e->file_path);
            }
            DB::table('exports')->where('id', $e->id)->update(['file_path' => null, 'status' => 'expired', 'updated_at' => now()]);
            $expired++;
        });

        return ['failed' => $failed, 'expired' => $expired];
    }
}
