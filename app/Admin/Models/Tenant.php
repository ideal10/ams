<?php

namespace App\Admin\Models;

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

    public function financieroDB(): ConnectionInterface
    {
        return DB::connectUsing('tenant' . $this->id . '_financierodb', array_merge(config('database.connections.financiero'), $this->financiero_db), true);
    }

    public function financieroDBClose(): void
    {
        DB::disconnect('tenant' . $this->id . '_financierodb');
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
