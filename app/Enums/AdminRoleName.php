<?php

namespace App\Enums;

/**
 * Fixed Admin roles (guard `admin`). Every other Admin role is created from
 * the roles matrix. The Super admin passes every check through `Gate::before`,
 * so it is left with no permissions attached, cannot be edited or deleted,
 * and is the only role that manages users and roles without limits.
 */
enum AdminRoleName: string
{
    case SuperAdmin = 'Super admin';

    public const GUARD = 'admin';
}
