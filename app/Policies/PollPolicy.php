<?php

namespace App\Policies;

use App\Models\Poll;
use App\Models\User;

class PollPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function viewTrashed(User $user): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function view(User $user, Poll $poll): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function viewStats(User $user, Poll $poll): bool
    {
        return $user->isAdmin() || $user->isAnalyst();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Poll $poll): bool
    {
        return $user->isAdmin() && ! $poll->trashed();
    }

    public function changeStatus(User $user, Poll $poll): bool
    {
        return $user->isAdmin() && ! $poll->trashed();
    }

    public function copy(User $user, Poll $poll): bool
    {
        return $user->isAdmin() && ! $poll->trashed();
    }

    public function import(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Poll $poll): bool
    {
        return $user->isAdmin() && ! $poll->trashed();
    }
}
