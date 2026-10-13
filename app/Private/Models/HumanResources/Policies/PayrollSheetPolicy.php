<?php

namespace App\Private\Models\HumanResources\Policies;

use App\Private\Enums\Authorization\Permission;
use App\Private\Models\HumanResources\PayrollSheet;
use App\Private\Models\PrivateUser as User;

class PayrollSheetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::PayrollSheetsView->value);
    }

    public function view(User $user, PayrollSheet $payrollSheet): bool
    {
        return $user->can(Permission::PayrollSheetsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::PayrollSheetsCreate->value);
    }

    public function update(User $user, PayrollSheet $payrollSheet): bool
    {
        return $user->can(Permission::PayrollSheetsCreate->value);
    }

    public function delete(User $user, PayrollSheet $payrollSheet): bool
    {
        return $user->can(Permission::PayrollSheetsDelete->value);
    }

    public function restore(User $user, PayrollSheet $payrollSheet): bool
    {
        return $user->can(Permission::PayrollSheetsDelete->value);
    }

    public function forceDelete(User $user, PayrollSheet $payrollSheet): bool
    {
        return $user->can(Permission::PayrollSheetsDelete->value);
    }
}
