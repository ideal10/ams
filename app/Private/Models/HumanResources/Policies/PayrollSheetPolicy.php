<?php

namespace App\Private\Models\HumanResources\Policies;

use App\Private\Models\HumanResources\PayrollSheet;
use App\Private\Models\PrivateUser as User;

class PayrollSheetPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PayrollSheet $payrollSheet): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, PayrollSheet $payrollSheet): bool
    {
        return true;
    }

    public function delete(User $user, PayrollSheet $payrollSheet): bool
    {
        return true;
    }

    public function restore(User $user, PayrollSheet $payrollSheet): bool
    {
        return true;
    }

    public function forceDelete(User $user, PayrollSheet $payrollSheet): bool
    {
        return true;
    }
}
