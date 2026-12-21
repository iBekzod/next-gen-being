<?php

namespace App\Domain\Profile\Replay;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Support\Replayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rebuilds POST /messages from the stored pair; profile and quota are CURRENT (no AI call, no new charge). */
class MessagePairReplay implements Replayable
{
    public function __construct(private readonly ChatPresenter $presenter)
    {
    }

    public function replay(Request $request, array $ref): JsonResponse
    {
        $profile = Profile::findOrFail($request->route('profile')?->id ?? $request->route('profile'));
        $u = ProfileMessage::where('profile_id', $profile->id)->findOrFail($ref['user_message_id']);
        $a = ProfileMessage::where('profile_id', $profile->id)->findOrFail($ref['assistant_message_id']);

        return response()->json($this->presenter->pair($u, $a, $profile, $request->user()));
    }
}
