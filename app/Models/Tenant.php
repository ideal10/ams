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
 * @property string $department
 * @property string|null $entity
 * @property string|null $identification_number
 * @property string|null $identification_type
 * @property string|null $slogan
 * @property string|null $address
 * @property string|null $email
 * @property string|null $website
 * @property string|null $phone_number
 * @property string|null $bank_account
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
            'department',
            'entity',
            'identification_number',
            'identification_type',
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
            config('tenancy.database.prefix', 'tenant_') . $this->id . '_legacy_connection' . config('tenancy.database.suffix'),
            array_merge(config('database.connections.legacy'), $this->legacy_database_credentials),
            force: true
        );
    }

    public function legacyDatabaseClose(): void
    {
        DB::disconnect(config('tenancy.database.prefix', 'tenant_') . $this->id . '_legacy_connection' . config('tenancy.database.suffix'));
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
