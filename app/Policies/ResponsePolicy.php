<?php

namespace App\Policies;

use App\Models\Poll;
use App\Models\Response;
use App\Models\User;

class ResponsePolicy
{
    public function viewAny(User $user, Poll $poll): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function export(User $user, Poll $poll): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function toggleExclude(User $user, Response $response): bool
    {
        return $user->isAdmin();
    }
}
