<?php

namespace App\Models;

use App\Admin\Models\ElectronicPaymentSetting;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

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

    public function electronicPaymentSettings(): HasMany
    {
        return $this->hasMany(ElectronicPaymentSetting::class);
    }
}
