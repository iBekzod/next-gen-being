<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\SlugReservation;
use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;

/**
 * Who may use which public slug. Order of checks (first failure wins):
 * format -> reserved/impersonation -> taken (incl. soft-deleted) -> held by someone else.
 */
class SlugPolicy
{
    public const OK = 'ok';
    public const INVALID = 'invalid_format';
    public const RESERVED = 'reserved';
    public const IMPERSONATION = 'impersonation';
    public const TAKEN = 'taken';

    /** Look-alike folding: 0->o, 1->i|l, 3->e, 4->a, 5->s, 7->t, $ is not allowed anyway. */
    private const FOLD = ['0' => ['o'], '1' => ['i', 'l'], '3' => ['e'], '4' => ['a'], '5' => ['s'], '7' => ['t']];

    public function normalize(string $slug): string
    {
        return mb_strtolower(trim($slug));
    }

    /** @return array{available:bool, code:string} */
    public function check(string $slug, ?User $for = null, ?string $ignoreProfileId = null): array
    {
        $slug = $this->normalize($slug);
        $len = mb_strlen($slug);
        $min = (int) config('profile.slug.min');
        $max = (int) config('profile.slug.max');

        if ($len < $min || $len > $max || ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            return $this->r(self::INVALID);
        }

        $holdBy = SlugReservation::active()->where('slug', $slug)->first();
        $heldForUser = $holdBy && $this->mayUseReservation($holdBy, $for);

        if (! $heldForUser) {
            if ($this->isReserved($slug)) {
                return $this->r(self::RESERVED);
            }
            if ($this->isImpersonation($slug)) {
                return $this->r(self::IMPERSONATION);
            }
        }

        $taken = Profile::withTrashed()->where('slug', $slug)
            ->when($ignoreProfileId, fn ($q) => $q->where('id', '!=', $ignoreProfileId))->exists();
        if ($taken) {
            return $this->r(self::TAKEN);
        }

        if ($holdBy && ! $heldForUser) {
            return $this->r(self::RESERVED);
        }

        return ['available' => true, 'code' => self::OK];
    }

    public function isReserved(string $slug): bool
    {
        $reserved = array_map('strtolower', config('profile.slug.reserved'));
        foreach ($this->variants($slug) as $v) {
            if (in_array($v, $reserved, true)) {
                return true;
            }
        }

        return false;
    }

    public function isImpersonation(string $slug): bool
    {
        $stems = config('profile.slug.protected_stems');
        $affixes = config('profile.slug.impersonation_affixes');
        $parts = explode('-', $slug);

        // brand/famous stem at the start (nextgenbeing-fan, g00gle...) or as a whole hyphen part (foo-google)
        foreach ($stems as $stem) {
            foreach ($this->variants($slug) as $v) {
                if (str_starts_with($v, $stem)) {
                    return true;
                }
            }
            foreach ($parts as $part) {
                if (in_array($stem, $this->foldWord($part), true)) {
                    return true;
                }
            }
        }
        // admin-foo, foo-official, support-x ... (only as a first/last hyphen part of a multi-part slug)
        if (count($parts) > 1) {
            foreach ([reset($parts), end($parts)] as $edge) {
                if (array_intersect($this->foldWord($edge), $affixes)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Reservation owner can still claim: reason=owner needs the verified owner email, others need holder_user_id. */
    private function mayUseReservation(SlugReservation $r, ?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($r->holder_user_id !== null && (int) $r->holder_user_id === (int) $user->id) {
            return true;
        }
        if ($r->reason === 'owner') {
            $owner = mb_strtolower((string) config('profile.owner_email'));

            return $owner !== '' && UserIdentity::where('user_id', $user->id)
                ->where('email', $owner)->where('email_verified', true)->exists();
        }

        return false;
    }

    /** Slug with hyphens removed plus look-alike substitutions (all combinations, small set). @return string[] */
    private function variants(string $slug): array
    {
        $plain = str_replace('-', '', $slug);

        return array_values(array_unique(array_merge([$slug, $plain], $this->foldWord($plain))));
    }

    /** @return string[] */
    private function foldWord(string $w): array
    {
        $out = [''];
        foreach (str_split($w) as $ch) {
            $opts = self::FOLD[$ch] ?? [$ch];
            $next = [];
            foreach ($out as $prefix) {
                foreach ($opts as $o) {
                    $next[] = $prefix.$o;
                }
            }
            $out = array_slice($next, 0, 64); // bound the blow-up on long digit runs
        }

        return array_values(array_unique(array_merge($out, [$w])));
    }

    private function r(string $code): array
    {
        return ['available' => false, 'code' => $code];
    }
}
