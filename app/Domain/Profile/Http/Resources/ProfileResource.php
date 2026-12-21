<?php

namespace App\Domain\Profile\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property \App\Domain\Profile\Models\Profile $resource */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'url' => 'https://'.config('profile.domain').'/'.$p->slug,
            'status' => $p->status,
            'template' => \App\Domain\Profile\Doc\ProfileDoc::theme($p->theme_json)['template'],
            'is_paid' => $p->is_paid,
            'schema_version' => $p->schema_version,
            'version' => (int) $p->version,
            'profile_lang' => $p->profile_lang,
            'data' => \App\Domain\Profile\Doc\ProfileDoc::forJson(\App\Domain\Profile\Doc\ProfileDoc::normalize($p->data_json)),
            'theme' => \App\Domain\Profile\Doc\ProfileDoc::theme($p->theme_json),
            'published_at' => $p->published_at?->toIso8601String(),
            'slug_changed_at' => $p->slug_changed_at?->toIso8601String(),
            'created_at' => $p->created_at?->toIso8601String(),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }
}
