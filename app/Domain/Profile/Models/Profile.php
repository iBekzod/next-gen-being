<?php

namespace App\Domain\Profile\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Profile extends Model
{
    use HasUuids, SoftDeletes;

    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const SUSPENDED = 'suspended';

    // user_id / status / is_paid are never mass-assignable from a request.
    protected $fillable = ['slug', 'template', 'theme_json', 'data_json', 'section_order', 'section_hidden', 'index_allowed', 'contact_visibility'];

    protected $casts = [
        'theme_json' => 'array',
        'data_json' => 'array',
        'section_order' => 'array',
        'section_hidden' => 'array',
        'index_allowed' => 'boolean',
        'is_paid' => 'boolean',
        'schema_version' => 'integer',
        'version' => 'integer',
        'published_at' => 'datetime',
        'slug_changed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
