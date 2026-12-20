<?php

namespace App\Domain\Profile\Policies;

use App\Domain\Profile\Models\Profile;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Object-level authorisation (OWASP API1). Foreign profiles answer 404, never 403, so ids cannot be probed. */
class ProfilePolicy
{
    public function view(User $user, Profile $profile): Response
    {
        return $this->owns($user, $profile);
    }

    public function update(User $user, Profile $profile): Response
    {
        return $this->owns($user, $profile);
    }

    public function delete(User $user, Profile $profile): Response
    {
        return $this->owns($user, $profile);
    }

    private function owns(User $user, Profile $profile): Response
    {
        return (int) $profile->user_id === (int) $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
