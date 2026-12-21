<?php

namespace App\Office\Models\Parties;

use App\Contracts\HasPiiFields;
use App\Enums\IdType;
use App\Enums\PiiMaskType;
use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Parties\PersonType;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\PropertyOwner;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Party
 *
 * A person or organization the entity deals with, one per identification
 * number: a copy of Financiero's `terceros` for the fields both share
 * (SHARED; Financiero holds the primary copy), plus what only AMS keeps
 * (`notes`). Written only by `PartyWriter` and `PartySynchronizer`.
 *
 * A party is linked once Financiero has it (`financiero_linked_at`);
 * `financiero_fingerprint` is the fingerprint of its shared fields there
 * when they were last copied, and `financiero_synced_at` when that was.
 * Property tax creates local parties only (never in `terceros`).
 *
 * @property string $id
 * @property IdType $identification_type
 * @property string $identification_number
 * @property string|null $verification_digit
 * @property PersonType $person_type
 * @property string $name
 * @property string|null $first_name
 * @property string|null $middle_name
 * @property string|null $first_surname
 * @property string|null $second_surname
 * @property string|null $business_name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $mobile_phone
 * @property string|null $email
 * @property string|null $website
 * @property string|null $department_code
 * @property string|null $municipality_code
 * @property string|null $tax_regime
 * @property bool $is_taxpayer
 * @property bool $is_active
 * @property string|null $notes
 * @property int|null $financiero_id
 * @property CarbonInterface|null $financiero_linked_at
 * @property string|null $financiero_fingerprint
 * @property CarbonInterface|null $financiero_synced_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Party extends Model implements HasPiiFields
{
    use AuditsChanges, HasFactory, HasUlids;

    /** The fields Financiero's `terceros` holds too, and is the primary copy of. */
    public const array SHARED = [
        'identification_type', 'identification_number', 'verification_digit', 'person_type', 'name',
        'first_name', 'middle_name', 'first_surname', 'second_surname', 'business_name',
        'address', 'phone', 'mobile_phone', 'email', 'website', 'department_code', 'municipality_code',
        'tax_regime', 'is_taxpayer', 'is_active',
    ];

    /** The fields only AMS keeps. */
    public const array LOCAL = ['notes'];

    protected $fillable = [...self::SHARED, ...self::LOCAL];

    public function piiFields(): array
    {
        return [
            'name' => PiiMaskType::PARTIAL_START,
            'identification_number' => PiiMaskType::PARTIAL_END,
        ];
    }

    protected function casts(): array
    {
        return [
            'identification_type' => IdType::class,
            'person_type' => PersonType::class,
            'is_taxpayer' => 'boolean',
            'is_active' => 'boolean',
            'financiero_id' => 'integer',
            'financiero_linked_at' => 'datetime',
            'financiero_synced_at' => 'datetime',
        ];
    }

    public function isLinkedToFinanciero(): bool
    {
        return $this->financiero_linked_at !== null;
    }

    public function propertyOwners(): HasMany
    {
        return $this->hasMany(PropertyOwner::class);
    }

    public function taxpayerAccounts(): HasMany
    {
        return $this->hasMany(TaxpayerAccount::class);
    }
}
