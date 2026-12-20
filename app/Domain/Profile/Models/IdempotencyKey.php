<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['response_body' => 'array', 'expires_at' => 'datetime'];
}
