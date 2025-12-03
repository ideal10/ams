<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\ConnectionInterface;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Tenant
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'entity',
            'department',
            'identification_number',
            'slogan',
            'address',
            'email',
            'website',
            'phone_number',
            'bank_account',
            'created_at',
            'updated_at',
        ];
    }

    public function financieroDB(): ConnectionInterface
    {
        return DB::connectUsing(
            'tenant' . $this->id . '_connection_financierodb',
            array_merge(config('database.connections.financiero'), $this->financiero_db),
            force: true
        );
    }

    public function financieroDBClose(): void
    {
        DB::disconnect('tenant' . $this->id . '_connection_financierodb');
    }

    /**
     * @param callable $callback
     */
    public function usingFinancieroDB(callable $callback): void
    {
        $db = $this->financieroDB();
        $callback($db);
        $this->financieroDBClose();
    }
}
