<?php

namespace App\Domain\Profile\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserIdentity extends Model
{
    use HasUuids;

    public const GOOGLE = 'google';
    public const APPLE = 'apple';
    public const EMAIL = 'email';
    public const PHONE = 'phone';

    protected $guarded = ['id'];

    protected $hidden = ['apple_refresh_token', 'subject'];

    protected $casts = [
        'email_verified' => 'boolean',
        'apple_refresh_token' => 'encrypted',
        'last_login_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
