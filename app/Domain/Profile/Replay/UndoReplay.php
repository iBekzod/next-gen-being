<?php

namespace App\Domain\Profile\Replay;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Support\Replayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UndoReplay implements Replayable
{
    public function __construct(private readonly ChatPresenter $presenter)
    {
    }

    public function replay(Request $request, array $ref): JsonResponse
    {
        $profile = Profile::findOrFail($request->route('profile')?->id ?? $request->route('profile'));
        $m = ProfileMessage::where('profile_id', $profile->id)->findOrFail($ref['message_id']);

        return response()->json(['data' => ['message' => $this->presenter->message($m, $profile), 'profile' => $this->presenter->profile($profile)]]);
    }
}
