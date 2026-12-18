<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VoluntarySavingsCycle;

class VoluntarySavingsCyclePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function view(User $user, VoluntarySavingsCycle $cycle): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function update(User $user, VoluntarySavingsCycle $cycle): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function delete(User $user, VoluntarySavingsCycle $cycle): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }
}
