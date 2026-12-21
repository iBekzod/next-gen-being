<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiJob extends Model
{
    use HasUuids;

    public const ACTIVE = ['queued', 'running', 'extracting', 'analyzing'];
    public const TERMINAL = ['done', 'failed', 'canceled'];

    protected $guarded = [];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];

    protected $hidden = ['input_encrypted'];

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }
}
