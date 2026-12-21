<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Model;

class ProfileVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['data_json' => 'array', 'theme_json' => 'array'];
}
