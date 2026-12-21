<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\SanctionBase;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use App\Office\Models\Treasury\FiscalUnit;
use App\Traits\HasActiveState;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dated sanction rule (legacy `tesosanciones`, which only had a name and a
 * percentage the clerk ignored). Late filing and correction rules apply by
 * themselves; `OTHER` rules are added by staff. `rate` is a percentage of the
 * base, per month or fraction of delay when `per_month`, capped at
 * `maximum_rate`, and never below `minimum_fiscal_units` of the fiscal unit
 * (UVT) of the filing year.
 *
 * @property int $id
 * @property SanctionKind $kind
 * @property string $name
 * @property int $valid_from_year
 * @property int|null $valid_to_year
 * @property SanctionBase $base
 * @property string $rate
 * @property bool $per_month
 * @property string|null $maximum_rate
 * @property int|null $fiscal_unit_id
 * @property string|null $minimum_fiscal_units
 * @property string|null $financiero_code
 * @property string|null $statute_reference
 * @property bool $is_active
 * @property FiscalUnit|null $fiscalUnit
 */
class SanctionRule extends Model
{
    use AuditsChanges, HasActiveState, HasFactory;

    protected $table = 'ica_tax_sanction_rules';

    protected $fillable = [
        'kind', 'name', 'valid_from_year', 'valid_to_year', 'base', 'rate', 'per_month', 'maximum_rate',
        'fiscal_unit_id', 'minimum_fiscal_units', 'financiero_code', 'statute_reference', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kind' => SanctionKind::class,
            'base' => SanctionBase::class,
            'valid_from_year' => 'integer',
            'valid_to_year' => 'integer',
            'per_month' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function fiscalUnit(): BelongsTo
    {
        return $this->belongsTo(FiscalUnit::class);
    }

    public function appliesTo(int $fiscalYear): bool
    {
        return $this->valid_from_year <= $fiscalYear && ($this->valid_to_year === null || $this->valid_to_year >= $fiscalYear);
    }
}
