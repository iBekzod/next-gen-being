<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Services\AppConfigService;
use App\Domain\Profile\Services\SlugPolicy;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CreateProfile
{
    public function __construct(private readonly SlugPolicy $slugs, private readonly AppConfigService $config)
    {
    }

    public function handle(User $user, string $slug): Profile
    {
        $slug = $this->slugs->normalize($slug);
        $check = $this->slugs->check($slug, $user);
        if (! $check['available']) {
            throw $this->unavailable($check['code']);
        }
        $limit = (int) ($this->config->get('quotas')['free_profiles'] ?? 1);

        try {
            return DB::transaction(function () use ($user, $slug, $limit) {
                User::whereKey($user->id)->lockForUpdate()->first(); // serialise per-user creation
                if (Profile::where('user_id', $user->id)->count() >= $limit) {
                    throw ProfileApiException::make('profile_limit', 'Bepul profil limiti tugagan.', 403);
                }
                $p = new Profile(['slug' => $slug]);
                $p->user_id = $user->id;
                $p->status = Profile::DRAFT;
                $p->save();

                return $p;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->unavailable(SlugPolicy::TAKEN);
        }
    }

    public static function unavailable(string $reason): ProfileApiException
    {
        return ProfileApiException::make('slug_unavailable', match ($reason) {
            SlugPolicy::INVALID => 'Manzil 3-40 belgi: a-z, 0-9 va tire (chetida emas, ketma-ket emas).',
            SlugPolicy::RESERVED => 'Bu manzil band qilingan.',
            SlugPolicy::IMPERSONATION => 'Bu manzil boshqa nom yoki brendga o\'xshab ketadi.',
            default => 'Bu manzil band.',
        }, 422, 'slug', ['reason' => $reason]);
    }
}
