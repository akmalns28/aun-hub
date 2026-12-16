<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewProfile(User $actor, User $profile): bool
    {
        return $actor->is_active && $actor->is($profile) && $actor->can('profile.view');
    }
}
