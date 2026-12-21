<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Services\AppConfigService;
use Illuminate\Http\JsonResponse;

class ConfigController
{
    public function __invoke(AppConfigService $config): JsonResponse
    {
        return response()->json($config->public() + ['server_time' => now()->toIso8601String()])
            ->header('Cache-Control', 'public, max-age=60');
    }
}
