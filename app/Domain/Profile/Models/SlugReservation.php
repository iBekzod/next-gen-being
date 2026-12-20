<?php

namespace App\Domain\Profile\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SlugReservation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['until' => 'datetime'];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('until')->orWhere('until', '>', now()));
    }
}
