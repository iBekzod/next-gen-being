<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\SlugReservation;
use App\Domain\Profile\Services\SlugPolicy;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Once per interval (30 days); the old slug redirects for 30 days and nobody else can take it meanwhile. */
class ChangeSlug
{
    public function __construct(private readonly SlugPolicy $slugs)
    {
    }

    /** Caller must have authorised `update` on $profile. */
    public function handle(User $user, Profile $profile, string $newSlug): Profile
    {
        $new = $this->slugs->normalize($newSlug);
        if ($new === $profile->slug) {
            return $profile;
        }
        $interval = (int) config('profile.account.slug_change_interval_days');
        if ($profile->slug_changed_at && $profile->slug_changed_at->gt(now()->subDays($interval))) {
            $next = $profile->slug_changed_at->copy()->addDays($interval);
            throw ProfileApiException::make('slug_change_too_soon', 'Manzilni oyda bir marta o\'zgartirish mumkin.', 429, 'slug', ['next_allowed_at' => $next->toIso8601String()]);
        }
        $check = $this->slugs->check($new, $user, $profile->id);
        if (! $check['available']) {
            throw CreateProfile::unavailable($check['code']);
        }

        try {
            $old0 = $profile->slug;
            $out = DB::transaction(function () use ($user, $profile, $new) {
                $profile = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
                $old = $profile->slug;
                // Reclaiming an own previous slug frees its redirect/hold row first.
                SlugReservation::where('slug', $new)->where('holder_user_id', $user->id)
                    ->whereIn('reason', ['redirect', 'deleted_hold'])->delete();
                $profile->slug = $new;
                $profile->slug_changed_at = now();
                $profile->save();
                $existing = SlugReservation::where('slug', $old)->first();
                if (! $existing || in_array($existing->reason, ['redirect', 'deleted_hold'], true)) {
                    SlugReservation::updateOrCreate(['slug' => $old], [
                        'reason' => 'redirect', 'holder_user_id' => $user->id, 'profile_id' => $profile->id,
                        'until' => now()->addDays((int) config('profile.account.slug_redirect_days')),
                    ]);
                }

                return $profile;
            });
            \App\Domain\Profile\Jobs\PurgeEdgeCacheJob::forProfile($out->id, $old0, $out->slug); // the old URL redirects now, the new one is live

            return $out;
        } catch (UniqueConstraintViolationException) {
            throw CreateProfile::unavailable(SlugPolicy::TAKEN);
        }
    }
}
