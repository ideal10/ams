<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\TaxpayerRegime;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Models\Parties\Party;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An ICA taxpayer in the entity's registry (RIT; legacy
 * `tesorepresentantelegal`). Who it is (name, identification, contact data)
 * lives on its party; the registry keeps only what ICA needs.
 *
 * @property string $id
 * @property string $party_id
 * @property string|null $registration_number
 * @property string|null $commercial_name
 * @property TaxpayerRegime $regime
 * @property TaxpayerStatus $status
 * @property bool $is_withholding_agent
 * @property bool $is_self_withholder
 * @property bool $is_large_taxpayer
 * @property CarbonInterface $registered_on
 * @property CarbonInterface|null $cancelled_on
 * @property string|null $legacy_id
 * @property Party $party
 */
class Taxpayer extends Model
{
    use AuditsChanges, HasFactory, HasUlids;

    protected $table = 'ica_tax_taxpayers';

    protected $fillable = [
        'party_id', 'registration_number', 'commercial_name', 'regime', 'status', 'is_withholding_agent',
        'is_self_withholder', 'is_large_taxpayer', 'registered_on', 'cancelled_on', 'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'regime' => TaxpayerRegime::class,
            'status' => TaxpayerStatus::class,
            'is_withholding_agent' => 'boolean',
            'is_self_withholder' => 'boolean',
            'is_large_taxpayer' => 'boolean',
            'registered_on' => 'date',
            'cancelled_on' => 'date',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function representatives(): HasMany
    {
        return $this->hasMany(TaxpayerRepresentative::class);
    }

    public function establishments(): HasMany
    {
        return $this->hasMany(Establishment::class);
    }

    public function declarations(): HasMany
    {
        return $this->hasMany(Declaration::class);
    }

    public function simpleRegimeTransfers(): HasMany
    {
        return $this->hasMany(SimpleRegimeTransfer::class);
    }

    public function representations(): HasMany
    {
        return $this->hasMany(Representation::class);
    }

    public function accessCodes(): HasMany
    {
        return $this->hasMany(AccessCode::class);
    }
}
