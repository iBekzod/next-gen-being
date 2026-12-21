<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProfileAsset extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['pii_flags' => 'array', 'expires_at' => 'datetime'];
}
