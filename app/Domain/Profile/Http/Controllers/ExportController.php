<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Models\Export;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Services\ExportService;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController
{
    public function store(Request $request, Profile $profile, ExportService $exports): JsonResponse
    {
        Gate::authorize('view', $profile);
        $d = $request->validate([
            'format' => 'nullable|string|in:pdf,pdf-ats', 'paper' => 'nullable|string|in:a4,letter', 'lang' => 'nullable|string|in:uz,uz-Cyrl,ru,en',
        ]);
        $e = $exports->request($profile, $request->user()->id, $d['format'] ?? 'pdf', $d['paper'] ?? 'a4', $d['lang'] ?? ($profile->profile_lang ?: 'uz'));
        $request->attributes->set('idempotency.ref', ['type' => 'export', 'export_id' => $e->id]);

        return $this->body($exports, $e, 202);
    }

    public function show(Request $request, string $export, ExportService $exports): JsonResponse
    {
        $e = Export::where('user_id', $request->user()->id)->findOrFail($export);

        return $this->body($exports, $e, 200);
    }

    public function body(ExportService $exports, Export $e, int $status): JsonResponse
    {
        return response()->json(['data' => ['export' => $exports->present($e)]], $status);
    }

    /** Signed, short-lived link; no bearer needed so the browser/OS can download it directly. */
    public function download(string $export, ExportService $exports): StreamedResponse
    {
        $e = Export::findOrFail($export);
        if ($e->status !== 'ready' || ! $e->expires_at || $e->expires_at->isPast() || ! $e->file_path) {
            throw ProfileApiException::make('not_found', 'Fayl topilmadi yoki muddati tugagan.', 404);
        }
        $disk = Storage::disk(config('profile.storage_disk'));
        if (! $disk->exists($e->file_path)) {
            throw ProfileApiException::make('not_found', 'Fayl topilmadi yoki muddati tugagan.', 404);
        }

        return $disk->download($e->file_path, $exports->filename($e), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
