<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'imagen',
            'created_at',
            'updated_at',
        ];
    }

    public function financieroDB()
    {
        return DB::connectUsing('financiero', array_merge(config('database.connections.financiero'), $this->financiero_db));
    }
}
