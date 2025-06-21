<?php

namespace App\Organization\Models\GestionHumana\Policies;

use App\Organization\Models\GestionHumana\RawPlanilla;
use App\Organization\Models\OrganizationUser as User;
use Illuminate\Auth\Access\Response;

class RawPlanillaPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, RawPlanilla $rawPlanilla): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, RawPlanilla $rawPlanilla): bool
    {
        return true;
    }

    public function delete(User $user, RawPlanilla $rawPlanilla): bool
    {
        return true;
    }

    public function restore(User $user, RawPlanilla $rawPlanilla): bool
    {
        return true;
    }

    public function forceDelete(User $user, RawPlanilla $rawPlanilla): bool
    {
        return true;
    }
}
