<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Actions\RequestAccountDeletion;
use App\Domain\Profile\Actions\RestoreAccount;
use App\Domain\Profile\Http\Resources\MeResource;
use App\Domain\Profile\Models\ProfileAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeController
{
    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    public function update(Request $request): MeResource
    {
        $d = $request->validate([
            'name' => 'sometimes|required|string|min:1|max:120',
            'locale' => ['sometimes', Rule::in(['uz', 'uz-Cyrl', 'ru', 'en'])],
            'theme' => ['sometimes', Rule::in(['system', 'light', 'dark'])],
        ]);
        $user = $request->user();
        if (isset($d['name'])) {
            $user->forceFill(['name' => trim(strip_tags($d['name']))])->save();
        }
        $prefs = array_intersect_key($d, ['locale' => 1, 'theme' => 1]);
        if ($prefs) {
            ProfileAccount::firstOrCreate(['user_id' => $user->id])->update($prefs);
        }

        return new MeResource($user->refresh());
    }

    public function destroy(Request $request, RequestAccountDeletion $delete): JsonResponse
    {
        $request->validate(['confirm' => 'required|in:DELETE']);
        $acc = $delete->handle($request->user());

        return response()->json(['pending_deletion' => [
            'requested_at' => $acc->deletion_requested_at->toIso8601String(), 'purge_after' => $acc->purge_after->toIso8601String(),
        ]], 202);
    }

    public function restore(Request $request, RestoreAccount $restore): MeResource
    {
        $restore->handle($request->user());

        return new MeResource($request->user());
    }
}
