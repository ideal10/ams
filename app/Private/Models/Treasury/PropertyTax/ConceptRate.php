<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Support\Treasury\PropertyTax\DivisorLabeler;
use App\Traits\InMonthRangeScope;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * Property Tax Concept Rate
 *
 * The time-windowed value of a {@see Concept}: how much it charges, and the
 * fiscal year/month range it applies for. A Concept can own several rates
 * across different periods. Filters (which properties this rate applies to)
 * are scoped here rather than on the Concept, since applicability can change
 * from one period to the next.
 *
 * @property int $id
 * @property float $value The tax rate value
 * @property float|null $divisor A divisor for the rate, e.g., 100 for percentage rates
 * @property string|null $divisor_label
 * @property int $applies_from_year
 * @property int|null $applies_to_year
 * @property int|null $applies_from_month
 * @property int|null $applies_to_month
 * @property int $concept_id
 * @property Concept $concept
 * @property Collection<ConceptRateFilter> $filters
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ConceptRate extends Model
{
    use HasFactory, InMonthRangeScope, InYearRangeScope;

    protected $table = 'property_tax_concept_rates';

    protected $appends = [
        'divisor_label',
    ];

    protected $fillable = [
        'value',
        'divisor',
        'applies_from_year',
        'applies_to_year',
        'applies_from_month',
        'applies_to_month',
        'concept_id',
    ];

    public function concept(): BelongsTo
    {
        return $this->belongsTo(Concept::class);
    }

    public function filters(): BelongsToMany
    {
        return $this->belongsToMany(
            ConceptRateFilter::class,
            'property_tax_concept_rate_applied_filters',
            'concept_rate_id',
            'concept_rate_filter_id'
        );
    }

    protected function divisorLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => DivisorLabeler::label($this->divisor),
        );
    }
}
