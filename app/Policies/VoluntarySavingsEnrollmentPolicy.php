<?php

namespace App\Policies;

use App\Enums\VoluntarySavingsStatus;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;

class VoluntarySavingsEnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function view(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->isLeaderOrAdmin() || $enrollment->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        $activeCycle = VoluntarySavingsCycle::activeCycle();

        if (! $activeCycle) {
            return false;
        }

        return ! VoluntarySavingsEnrollment::query()
            ->where('voluntary_savings_cycle_id', $activeCycle->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    public function createManual(User $user): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function import(User $user): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function update(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isLeaderOrAdmin()) {
            return true;
        }

        return $enrollment->user_id === $user->id && $enrollment->canUserEditEnrollmentData();
    }

    public function downloadFormat(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        return $this->view($user, $enrollment);
    }

    public function uploadDocuments(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isLeaderOrAdmin()) {
            return true;
        }

        return $enrollment->user_id === $user->id
            && $enrollment->status !== VoluntarySavingsStatus::Approved;
    }

    public function review(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function markOriginals(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function export(User $user): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function delete(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }

    public function restore(User $user, VoluntarySavingsEnrollment $enrollment): bool
    {
        return $user->is_active && $user->isLeaderOrAdmin();
    }
}
