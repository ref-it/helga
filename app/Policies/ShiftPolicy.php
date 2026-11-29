<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Plan;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ShiftPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can create a shift on the given plan.
     */
    public function create(User $user, Plan $plan): bool
    {
        return $plan->isManageableBy($user);
    }

    /**
     * Determine whether the user can update the shift.
     */
    public function update(User $user, Shift $shift): bool
    {
        return $shift->plan->isManageableBy($user);
    }

    /**
     * Determine whether the user can permanently delete the shift.
     */
    public function forceDelete(User $user, Shift $shift): bool
    {
        return $shift->plan->isManageableBy($user);
    }
}
