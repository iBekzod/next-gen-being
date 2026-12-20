<?php

namespace App\Domain\Profile\Http\Middleware;

use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Support\ProfileApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While deletion is pending only /me, /me/restore and logout work (423 elsewhere). */
class BlockPendingDeletion
{
    public function handle(Request $request, Closure $next): Response
    {
        $acc = ProfileAccount::where('user_id', $request->user()->id)->first();
        if ($acc?->isPendingDeletion()) {
            throw ProfileApiException::make('account_pending_deletion', 'Hisob o\'chirish uchun navbatda. Qaytarishingiz mumkin.', 423, null, [
                'purge_after' => $acc->purge_after?->toIso8601String(),
            ]);
        }

        return $next($request);
    }
}
