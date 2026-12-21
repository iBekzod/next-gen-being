<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Services\ProfileSettingsService;
use App\Domain\Profile\Templates\TemplateRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Owner-only, non-AI writers: template, privacy, publish/unpublish. All behind Idempotency-Key (replay type `profile_state`). */
class ProfileSettingsController
{
    public function __construct(private readonly ProfileSettingsService $settings, private readonly ChatPresenter $presenter)
    {
    }

    public function template(Request $request, Profile $profile): JsonResponse
    {
        Gate::authorize('update', $profile);
        $d = $request->validate([
            'template' => ['required', 'string', 'max:40'],
            'base_version' => ['nullable', 'integer', 'min:0'],
        ]);
        // a hidden/unknown id is refused unless it is the one already in use (re-selecting it is a no-op); the engine enforces it
        return $this->done($request, $this->settings->setTemplate($profile, $d['template'], isset($d['base_version']) ? (int) $d['base_version'] : null), 'template');
    }

    public function privacy(Request $request, Profile $profile): JsonResponse
    {
        Gate::authorize('update', $profile);
        $d = $request->validate([
            'contact_visibility' => ['nullable', Rule::in(['hidden', 'public'])],
            'index_allowed' => ['nullable', 'boolean'],
            'base_version' => ['nullable', 'integer', 'min:0'],
        ]);
        $privacy = array_filter(['contact_visibility' => $d['contact_visibility'] ?? null, 'index_allowed' => isset($d['index_allowed']) ? (bool) $d['index_allowed'] : null], fn ($v) => $v !== null);
        if ($privacy === []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['contact_visibility' => 'contact_visibility yoki index_allowed kerak.']);
        }

        return $this->done($request, $this->settings->setPrivacy($profile, $privacy, isset($d['base_version']) ? (int) $d['base_version'] : null), 'privacy');
    }

    public function publish(Request $request, Profile $profile): JsonResponse
    {
        Gate::authorize('update', $profile);

        return $this->done($request, $this->settings->publish($profile), 'publish');
    }

    public function unpublish(Request $request, Profile $profile): JsonResponse
    {
        Gate::authorize('update', $profile);

        return $this->done($request, $this->settings->unpublish($profile), 'unpublish');
    }

    private function done(Request $request, Profile $p, string $type): JsonResponse
    {
        $request->attributes->set('idempotency.ref', ['type' => 'profile_state', 'op' => $type]);

        return response()->json(['data' => ['profile' => $this->presenter->profile($p)]]);
    }
}
