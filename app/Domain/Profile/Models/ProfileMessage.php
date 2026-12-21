<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProfileMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    // microsecond precision: the user/assistant pair is ordered by created_at
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = [];

    protected $casts = [
        'file_meta' => 'array', 'patch_json' => 'array', 'changes_json' => 'array', 'suggestions_json' => 'array',
        'undone_at' => 'datetime', 'created_at' => 'datetime',
    ];
}
