<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\ConnectionInterface;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    // protected $appends = ['wompi_webhook'];

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'imagen',
            'created_at',
            'updated_at',
        ];
    }

    public function financieroDB(array $config = []): ConnectionInterface
    {
        return DB::connectUsing('tenant' . $this->id . 'financiero', array_merge($this->financiero_db, config('database.connections.financiero'), $config), true);
    }

    public function financieroDBClose(): void
    {
        DB::disconnect('tenant' . $this->id . 'financiero');
    }

    /**
     * @param callable $callback
     */
    public function usingFinancieroDB(callable $callback)
    {
        $db = $this->financieroDB();
        $callback($db);
        $this->financieroDBClose();
    }
}
