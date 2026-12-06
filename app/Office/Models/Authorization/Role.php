<?php

namespace App\Office\Models\Authorization;

use App\Models\Concerns\AuditsChanges;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    use AuditsChanges;

    protected $table = 'roles';
}
