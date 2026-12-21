<?php

namespace App\Domain\Profile\Replay;

use App\Domain\Profile\Http\Controllers\CvController;
use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Services\JobPresenter;
use App\Domain\Profile\Services\QuotaService;
use App\Domain\Profile\Support\Replayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Same 202 answer, with the job's CURRENT status; never starts a second job. */
class CvJobReplay implements Replayable
{
    public function replay(Request $request, array $ref): JsonResponse
    {
        $profile = Profile::findOrFail($request->route('profile')?->id ?? $request->route('profile'));
        $job = AiJob::where('profile_id', $profile->id)->findOrFail($ref['job_id']);
        $msg = ProfileMessage::where('profile_id', $profile->id)->findOrFail($ref['user_message_id']);

        return app(CvController::class)->response($request, $profile, $job, $msg, app(ChatPresenter::class), app(JobPresenter::class), app(QuotaService::class));
    }
}
