<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;

/** JSON shapes of the chat API (plan 3.1/3.2). One place, so replay returns exactly what the first answer had. */
class ChatPresenter
{
    public function __construct(private readonly QuotaService $quota)
    {
    }

    public function message(ProfileMessage $m, Profile $profile): array
    {
        return [
            'id' => $m->id,
            'role' => $m->role,
            'kind' => $m->kind,
            'text' => (string) $m->content,
            'file' => $m->file_meta,
            'changes' => $m->changes_json ?? [],
            'undoable' => $m->role === 'assistant' && $m->version_after !== null && $m->undone_at === null && (int) $profile->version === (int) $m->version_after,
            'undone' => $m->undone_at !== null,
            'suggestions' => $m->suggestions_json ?? [],
            'created_at' => $m->created_at?->toIso8601String(),
            'job_id' => $m->job_id,
            'pending' => $m->status === 'pending',
        ];
    }

    public function profile(Profile $p): array
    {
        return [
            'version' => (int) $p->version,
            'status' => $p->status,
            'published_at' => $p->published_at?->toIso8601String(),
            'updated_at' => $p->updated_at?->toIso8601String(),
            'data' => ProfileDoc::forJson(ProfileDoc::normalize($p->data_json)),
            'theme' => ProfileDoc::theme($p->theme_json),
            'profile_lang' => $p->profile_lang,
        ];
    }

    public function quota(\App\Models\User $user): array
    {
        $s = $this->quota->snapshot($user);

        return ['used' => $s['chat']['used'], 'limit' => $s['chat']['limit'], 'remaining' => $s['chat']['remaining'], 'resets_at' => $s['resets_at'], 'chat_day' => $s['chat_day']];
    }

    /** Full POST /messages answer. */
    public function pair(ProfileMessage $user, ProfileMessage $assistant, Profile $profile, \App\Models\User $owner, array $pii = []): array
    {
        return ['data' => [
            'user_message' => $this->message($user, $profile),
            'assistant_message' => $this->message($assistant, $profile),
            'profile' => $this->profile($profile),
            'patch' => $assistant->patch_json ?? [],
            'quota' => $this->quota($owner),
            'pii' => $pii,
        ]];
    }
}
