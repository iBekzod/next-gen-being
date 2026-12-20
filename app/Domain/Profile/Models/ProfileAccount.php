<?php

namespace App\Domain\Profile\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileAccount extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'created_via_app' => 'boolean',
        'deletion_requested_at' => 'datetime',
        'purge_after' => 'datetime',
        'restored_at' => 'datetime',
        'purged_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPendingDeletion(): bool
    {
        return $this->deletion_requested_at !== null && $this->purged_at === null;
    }
}
