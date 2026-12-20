<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Model;

class AppConfigEntry extends Model
{
    protected $table = 'app_config';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    public const CREATED_AT = null;

    protected $guarded = [];

    protected $casts = ['value' => 'array'];
}
