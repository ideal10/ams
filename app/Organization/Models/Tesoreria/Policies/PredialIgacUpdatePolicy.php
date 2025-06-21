<?php

namespace App\Organization\Models\Tesoreria\Policies;

use App\Organization\Models\Tesoreria\PredialIgacUpdate;
use App\Models\OrganizationUser;
use Illuminate\Auth\Access\Response;

class PredialIgacUpdatePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, PredialIgacUpdate $predialIgacUpdate): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, PredialIgacUpdate $predialIgacUpdate): bool
    {
        return true;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, PredialIgacUpdate $predialIgacUpdate): bool
    {
        return true;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, PredialIgacUpdate $predialIgacUpdate): bool
    {
        return true;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, PredialIgacUpdate $predialIgacUpdate): bool
    {
        return true;
    }
}
