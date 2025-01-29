<?php

namespace App\Models\GestionHumana\Policies;

use App\Models\GestionHumana\RawPlanilla;
use App\Models\User;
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
