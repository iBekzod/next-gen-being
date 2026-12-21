<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Model;

class QuotaUsage extends Model
{
    protected $table = 'quota_usage';
    public $timestamps = false;
    protected $guarded = ['id'];
}
