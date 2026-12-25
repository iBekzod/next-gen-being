<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** Anonymous market funnel step (no email, user or IP is stored). */
class FunnelEvent extends Model
{
    public const UPDATED_AT = null;

    public const EMAIL_GATE = 'email_gate';

    public const CHECKOUT = 'checkout';

    protected $fillable = ['type', 'subject'];

    /** Counting must never break the email gate or the checkout. */
    public static function record(string $type, ?string $subject = null): void
    {
        try {
            static::create(['type' => $type, 'subject' => $subject]);
        } catch (\Throwable $e) {
            Log::warning('Funnel event not recorded', ['type' => $type, 'error' => $e->getMessage()]);
        }
    }
}
