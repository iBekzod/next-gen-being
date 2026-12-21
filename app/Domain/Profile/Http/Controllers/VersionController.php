<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Services\VersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VersionController
{
    public function index(Profile $profile, VersionService $versions): JsonResponse
    {
        Gate::authorize('view', $profile);

        return response()->json(['data' => $versions->list($profile)]);
    }

    public function restore(Request $request, Profile $profile, int $version, VersionService $versions, ChatPresenter $presenter): JsonResponse
    {
        Gate::authorize('update', $profile);
        $fresh = $versions->restore($profile, $version);
        $request->attributes->set('idempotency.ref', ['type' => 'restore', 'version' => $version, 'version_after' => (int) $fresh->version]);

        return response()->json(['data' => ['profile' => $presenter->profile($fresh)]]);
    }
}
