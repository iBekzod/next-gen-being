<?php

namespace App\Domain\Profile\Policies;

use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserIdentityPolicy
{
    public function delete(User $user, UserIdentity $identity): Response
    {
        return (int) $identity->user_id === (int) $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
