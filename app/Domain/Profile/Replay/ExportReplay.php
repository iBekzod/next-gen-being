<?php

namespace App\Domain\Profile\Replay;

use App\Domain\Profile\Http\Controllers\ExportController;
use App\Domain\Profile\Models\Export;
use App\Domain\Profile\Services\ExportService;
use App\Domain\Profile\Support\Replayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Same export, CURRENT status (and a fresh signed link when ready); never renders again. */
class ExportReplay implements Replayable
{
    public function replay(Request $request, array $ref): JsonResponse
    {
        $e = Export::where('user_id', $request->user()->id)->findOrFail($ref['export_id']);

        return app(ExportController::class)->body(app(ExportService::class), $e, 202);
    }
}
