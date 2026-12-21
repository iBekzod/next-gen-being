<?php

namespace App\Domain\Profile\Replay;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Support\Replayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestoreReplay implements Replayable
{
    public function __construct(private readonly ChatPresenter $presenter)
    {
    }

    public function replay(Request $request, array $ref): JsonResponse
    {
        $profile = Profile::findOrFail($request->route('profile')?->id ?? $request->route('profile'));

        return response()->json(['data' => ['profile' => $this->presenter->profile($profile)]]);
    }
}
