<?php

namespace App\Policies;

use App\Models\ShortLink;
use App\Models\User;

class ShortLinkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function toggle(User $user, ShortLink $shortLink): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ShortLink $shortLink): bool
    {
        return $user->isAdmin();
    }
}
