<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Services\AppConfigService;
use App\Domain\Profile\Templates\TemplateRegistry;
use Illuminate\Http\JsonResponse;

class ConfigController
{
    public function __invoke(AppConfigService $config): JsonResponse
    {
        // preview_url stays null until the render pipeline ships preview images
        $templates = array_map(fn (array $t) => $t + ['preview_url' => null], TemplateRegistry::publicList());

        return response()->json($config->public() + [
            'templates_version' => substr(sha1((string) json_encode($templates)), 0, 12),
            'templates' => $templates,
            'server_time' => now()->toIso8601String(),
        ])
            ->header('Cache-Control', 'public, max-age=60');
    }
}
