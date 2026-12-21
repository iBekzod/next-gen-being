<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Services\ChatService;
use App\Domain\Profile\Services\UndoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController
{
    public function index(Request $request, Profile $profile, ChatPresenter $presenter): JsonResponse
    {
        Gate::authorize('view', $profile);
        $d = $request->validate(['limit' => 'nullable|integer|min:1|max:100', 'before' => 'nullable|uuid']);
        $limit = (int) ($d['limit'] ?? 30);

        $q = ProfileMessage::where('profile_id', $profile->id)->whereIn('status', ['done', 'pending']); // pending = CV message until its job ends; failed stays hidden
        if (! empty($d['before'])) {
            $cursor = ProfileMessage::where('profile_id', $profile->id)->find($d['before']);
            if ($cursor) {
                $q->where('created_at', '<', $cursor->getRawOriginal('created_at')); // raw string keeps the microseconds
            }
        }
        $rows = $q->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $page = $rows->take($limit)->reverse()->values();

        return response()->json([
            'data' => $page->map(fn ($m) => $presenter->message($m, $profile))->all(),
            'next_cursor' => $more ? $page->first()->id : null,
        ]);
    }

    public function store(Request $request, Profile $profile, ChatService $chat, ChatPresenter $presenter): JsonResponse
    {
        Gate::authorize('update', $profile);
        $d = $request->validate([
            'text' => ['required', 'string', 'min:1', 'max:2000'],
            'base_version' => ['nullable', 'integer', 'min:0'],
            'locale' => ['nullable', 'in:uz,ru,en'],
        ]);
        if (trim($d['text']) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['text' => 'Xabar bo\'sh.']);
        }
        $locale = $d['locale'] ?? $this->localeFromHeader($request);

        [$u, $a, $fresh, $pii] = $chat->send($request->user(), $profile, trim($d['text']), isset($d['base_version']) ? (int) $d['base_version'] : null, $locale, $request);
        $request->attributes->set('idempotency.ref', ['type' => 'message_pair', 'user_message_id' => $u->id, 'assistant_message_id' => $a->id]);

        return response()->json($presenter->pair($u, $a, $fresh, $request->user(), $pii));
    }

    public function undo(Request $request, Profile $profile, string $message, UndoService $undo, ChatPresenter $presenter): JsonResponse
    {
        Gate::authorize('update', $profile);
        $m = ProfileMessage::where('profile_id', $profile->id)->findOrFail($message);
        $m = $undo->undo($profile, $m);
        $fresh = Profile::findOrFail($profile->id);
        $request->attributes->set('idempotency.ref', ['type' => 'undo', 'message_id' => $m->id, 'version_after' => (int) $fresh->version]);

        return response()->json(['data' => ['message' => $presenter->message($m, $fresh), 'profile' => $presenter->profile($fresh)]]);
    }

    private function localeFromHeader(Request $request): string
    {
        $l = strtolower(substr((string) $request->header('Accept-Language', ''), 0, 2));

        return in_array($l, ['uz', 'ru', 'en'], true) ? $l : 'uz';
    }
}
