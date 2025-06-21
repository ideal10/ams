<?php

namespace App\Organization\Models\Tesoreria\Policies;

use App\Models\OrganizationUser;
use App\Organization\Models\Tesoreria\CodigoDestinoEconomico;
use Illuminate\Auth\Access\Response;

class CodigoDestinoEconomicoPolicy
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
    public function view(User $user, CodigoDestinoEconomico $codigoDestinoEconomico): bool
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
    public function update(User $user, CodigoDestinoEconomico $codigoDestinoEconomico): bool
    {
        return true;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CodigoDestinoEconomico $codigoDestinoEconomico): bool
    {
        return true;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, CodigoDestinoEconomico $codigoDestinoEconomico): bool
    {
        return true;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, CodigoDestinoEconomico $codigoDestinoEconomico): bool
    {
        return true;
    }
}
