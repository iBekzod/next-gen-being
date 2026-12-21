<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Services\JobPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class JobController
{
    public function show(Profile $profile, string $job, JobPresenter $jobs): JsonResponse
    {
        Gate::authorize('view', $profile);
        $j = AiJob::where('profile_id', $profile->id)->where('kind', 'cv')->findOrFail($job); // wrong profile / owner / unknown id = 404

        return response()->json(['data' => $jobs->full($j, $profile)]);
    }
}
