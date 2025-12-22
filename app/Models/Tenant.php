<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

/**
 * Tenant
 *
 * @property string $id
 * @property string $name
 * @property string $entity
 * @property string $department
 * @property string $identification_number
 * @property string $slogan
 * @property string $address
 * @property string $email
 * @property string $website
 * @property string $phone_number
 * @property string $bank_account
 * @property array $payment_processors
 * @property array $test_payment_processors
 * @property array $legacy_database_credentials
 * @property string $created_at
 * @property string $updated_at
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains, HasFactory;

    public static function getCustomColumns(): array
    {
        return array_merge(parent::getCustomColumns(), [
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
        ]);
    }

    public function legacyDatabase(): ConnectionInterface
    {
        return DB::connectUsing(
            'tenant_' . $this->id . '_legacy_connection',
            array_merge(config('database.connections.legacy'), $this->legacy_database_credentials),
            force: true
        );
    }

    public function legacyDatabaseClose(): void
    {
        DB::disconnect('tenant_' . $this->id . '_legacy_connection');
    }

    /**
     * @param callable $callback
     */
    public function usingLegacyDB(callable $callback): void
    {
        $db = $this->legacyDatabase();
        $callback($db);
        $this->legacyDatabaseClose();
    }
}
