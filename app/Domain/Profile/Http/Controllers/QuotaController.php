<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Services\CvAccess;
use App\Domain\Profile\Services\QuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuotaController
{
    public function show(Request $request, QuotaService $quota, CvAccess $cv): JsonResponse
    {
        return response()->json(['data' => $quota->snapshot($request->user()) + ['capabilities' => ['cv_upload' => $cv->allowed($request->user())]]]);
    }
}
