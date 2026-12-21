<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\QuotaReservation;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crash-safe quota: a charge is a `quota_reservations` row plus one atomic `UPDATE quota_usage ... WHERE counter < limit`.
 * commit() keeps the charge, release() refunds it to the period/day recorded ON THE RESERVATION (not "now"), and the
 * sweeper (ReservationSweeper) releases reservations whose request died. All limits come from app_config via getPath().
 */
class QuotaService
{
    public function __construct(private readonly AppConfigService $config)
    {
    }

    /**
     * @param 'chat'|'files' $scope
     * @throws ProfileApiException 429 quota_exceeded | daily_limit (nothing is left behind)
     */
    public function reserve(User $user, string $scope, ?string $aiJobId = null, int $ttlMinutes = 2): QuotaReservation
    {
        return DB::transaction(function () use ($user, $scope, $aiJobId, $ttlMinutes) {
            $period = QuotaPeriod::period();
            $today = QuotaPeriod::today();

            DB::table('quota_usage')->insertOrIgnore([
                'user_id' => $user->id, 'period' => $period, 'chat_count' => 0, 'file_count' => 0, 'chat_day' => null, 'chat_day_count' => 0,
            ]);
            $reservation = QuotaReservation::create([
                'id' => (string) Str::uuid(), 'user_id' => $user->id, 'period' => $period, 'day' => $today, 'scope' => $scope,
                'status' => 'reserved', 'ai_job_id' => $aiJobId, 'expires_at' => now()->addMinutes($ttlMinutes),
            ]);

            if ($scope === 'chat') {
                $monthly = (int) $this->config->getPath('quotas.chat_per_month');
                $daily = (int) $this->config->getPath('quotas.chat_per_day');
                $changed = DB::update(
                    'UPDATE quota_usage SET
                        chat_day_count = CASE WHEN chat_day = ?::date THEN chat_day_count + 1 ELSE 1 END,
                        chat_day = ?::date,
                        chat_count = chat_count + 1
                     WHERE user_id = ? AND period = ?
                       AND chat_count < ?
                       AND (chat_day IS NULL OR chat_day <> ?::date OR chat_day_count < ?)',
                    [$today, $today, $user->id, $period, $monthly, $today, $daily]
                );
                if ($changed === 0) {
                    $usage = DB::table('quota_usage')->where('user_id', $user->id)->where('period', $period)->first();
                    if ($usage->chat_count >= $monthly) {
                        throw ProfileApiException::make('quota_exceeded', 'Oylik xabar kvotasi tugadi.', 429, null,
                            ['scope' => 'chat', 'used' => (int) $usage->chat_count, 'limit' => $monthly, 'resets_at' => QuotaPeriod::resetsAt()]);
                    }
                    throw ProfileApiException::make('daily_limit', 'Bugungi xabar chegarasi tugadi.', 429, null,
                        ['scope' => 'chat_day', 'used' => (int) $usage->chat_day_count, 'limit' => $daily, 'resets_at' => QuotaPeriod::dayResetsAt()]);
                }
            } else {
                $limit = (int) $this->config->getPath('quotas.files_per_month');
                $changed = DB::update(
                    'UPDATE quota_usage SET file_count = file_count + 1 WHERE user_id = ? AND period = ? AND file_count < ?',
                    [$user->id, $period, $limit]
                );
                if ($changed === 0) {
                    $used = (int) DB::table('quota_usage')->where('user_id', $user->id)->where('period', $period)->value('file_count');
                    throw ProfileApiException::make('quota_exceeded', 'Oylik fayl kvotasi tugadi.', 429, null,
                        ['scope' => 'files', 'used' => $used, 'limit' => $limit, 'resets_at' => QuotaPeriod::resetsAt()]);
                }
            }

            return $reservation;
        });
    }

    /** reserved -> committed. False when it was no longer reserved (already released/committed). */
    public function commit(QuotaReservation|string $reservation): bool
    {
        $id = $reservation instanceof QuotaReservation ? $reservation->id : $reservation;

        return QuotaReservation::where('id', $id)->where('status', 'reserved')->update(['status' => 'committed']) === 1;
    }

    /** reserved -> released and the charge is refunded (once). False when it was not `reserved`. */
    public function release(QuotaReservation|string $reservation): bool
    {
        $id = $reservation instanceof QuotaReservation ? $reservation->id : $reservation;

        return DB::transaction(function () use ($id) {
            $changed = DB::table('quota_reservations')->where('id', $id)->where('status', 'reserved')->update(['status' => 'released']);
            if ($changed !== 1) {
                return false;
            }
            $r = DB::table('quota_reservations')->where('id', $id)->first();
            if ($r->scope === 'chat') {
                DB::update(
                    'UPDATE quota_usage SET
                        chat_count = GREATEST(chat_count - 1, 0),
                        chat_day_count = CASE WHEN chat_day = ?::date THEN GREATEST(chat_day_count - 1, 0) ELSE chat_day_count END
                     WHERE user_id = ? AND period = ?',
                    [$r->day, $r->user_id, $r->period]
                );
            } else {
                DB::update('UPDATE quota_usage SET file_count = GREATEST(file_count - 1, 0) WHERE user_id = ? AND period = ?', [$r->user_id, $r->period]);
            }

            return true;
        });
    }

    /** Shape of GET /quota (plus helpers for the chat response). */
    public function snapshot(User $user): array
    {
        $period = QuotaPeriod::period();
        $today = QuotaPeriod::today();
        $u = DB::table('quota_usage')->where('user_id', $user->id)->where('period', $period)->first();

        $chatLimit = (int) $this->config->getPath('quotas.chat_per_month');
        $filesLimit = (int) $this->config->getPath('quotas.files_per_month');
        $dayLimit = (int) $this->config->getPath('quotas.chat_per_day');
        $chat = (int) ($u->chat_count ?? 0);
        $files = (int) ($u->file_count ?? 0);
        $dayUsed = ($u && $u->chat_day === $today) ? (int) $u->chat_day_count : 0;

        return [
            'period' => $period,
            'resets_at' => QuotaPeriod::resetsAt(),
            'chat' => ['used' => $chat, 'limit' => $chatLimit, 'remaining' => max($chatLimit - $chat, 0)],
            'files' => ['used' => $files, 'limit' => $filesLimit, 'remaining' => max($filesLimit - $files, 0)],
            'chat_day' => ['used' => $dayUsed, 'limit' => $dayLimit],
        ];
    }
}
