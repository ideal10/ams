<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A concept's rate for a range of fiscal years: `rate / divisor` of the
 * concept's base, held between a minimum and a maximum. A concept may have
 * several rates for one year, told apart by `filters`; the matching one with
 * the highest `priority` applies.
 *
 * Filters (all optional, all must match): `activity_codes` (list of CIIU
 * codes, any declared), `regimes` (TaxpayerRegime values), `person_types`
 * (PersonType values), `min_establishments`, `max_establishments`,
 * `has_signs` (bool), `income_from`, `income_to` (line 16 amounts).
 *
 * @property int $id
 * @property int $concept_id
 * @property int $valid_from_year
 * @property int|null $valid_to_year
 * @property string $rate
 * @property int $divisor
 * @property string|null $minimum_amount
 * @property bool $minimum_without_base Legacy: the minimum is charged even with no income
 * @property string|null $maximum_amount
 * @property array<string, mixed>|null $filters
 * @property string|null $statute_reference
 * @property int $priority
 */
class ConceptRate extends Model
{
    use AuditsChanges, HasFactory;

    protected $table = 'ica_tax_concept_rates';

    protected $fillable = [
        'concept_id', 'valid_from_year', 'valid_to_year', 'rate', 'divisor', 'minimum_amount', 'minimum_without_base',
        'maximum_amount', 'filters', 'statute_reference', 'priority',
    ];

    protected function casts(): array
    {
        return [
            'valid_from_year' => 'integer',
            'valid_to_year' => 'integer',
            'divisor' => 'integer',
            'minimum_without_base' => 'boolean',
            'filters' => 'array',
            'priority' => 'integer',
        ];
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(Concept::class);
    }

    public function appliesTo(int $fiscalYear): bool
    {
        return $this->valid_from_year <= $fiscalYear && ($this->valid_to_year === null || $this->valid_to_year >= $fiscalYear);
    }
}
