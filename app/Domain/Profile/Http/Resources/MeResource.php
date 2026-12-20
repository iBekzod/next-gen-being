<?php

namespace App\Domain\Profile\Http\Resources;

use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\UserIdentity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property \App\Models\User $resource */
class MeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $u = $this->resource;
        $acc = ProfileAccount::firstOrCreate(['user_id' => $u->id]);
        $placeholder = str_ends_with((string) $u->email, '@noemail.profile.invalid');

        return [
            'id' => (string) $u->id,
            'name' => $u->name,
            'email' => $placeholder ? null : $u->email,
            'email_verified' => $u->email_verified_at !== null,
            'avatar' => $u->avatar,
            'locale' => $acc->locale,
            'theme' => $acc->theme,
            'identities' => UserIdentity::where('user_id', $u->id)->orderBy('created_at')->get()->map(fn ($i) => [
                'id' => $i->id, 'provider' => $i->provider, 'label' => $i->label,
                'email_verified' => $i->email_verified, 'linked_at' => $i->created_at?->toIso8601String(),
            ])->all(),
            'pending_deletion' => $acc->isPendingDeletion() ? [
                'requested_at' => $acc->deletion_requested_at->toIso8601String(),
                'purge_after' => $acc->purge_after?->toIso8601String(),
            ] : null,
            'created_at' => $u->created_at?->toIso8601String(),
        ];
    }
}
