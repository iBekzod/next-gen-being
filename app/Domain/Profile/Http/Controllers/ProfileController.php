<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Actions\ChangeSlug;
use App\Domain\Profile\Actions\CreateProfile;
use App\Domain\Profile\Http\Resources\ProfileResource;
use App\Domain\Profile\Models\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProfileController
{
    public function index(Request $request): JsonResponse
    {
        // Always scoped by the caller; there is no way to list another user's profiles.
        $rows = Profile::where('user_id', $request->user()->id)->orderByDesc('created_at')->get();

        return response()->json(['data' => ProfileResource::collection($rows)->resolve()]);
    }

    public function store(Request $request, CreateProfile $create): JsonResponse
    {
        $d = $request->validate(['slug' => 'required|string|max:80']);
        $p = $create->handle($request->user(), $d['slug']);

        return (new ProfileResource($p))->response()->setStatusCode(201);
    }

    public function show(Profile $profile): ProfileResource
    {
        Gate::authorize('view', $profile);

        return new ProfileResource($profile);
    }

    public function updateSlug(Request $request, Profile $profile, ChangeSlug $change): ProfileResource
    {
        Gate::authorize('update', $profile);
        $d = $request->validate(['slug' => 'required|string|max:80']);

        return new ProfileResource($change->handle($request->user(), $profile, $d['slug']));
    }
}
