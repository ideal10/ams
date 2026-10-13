<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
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
 * A concept's rate for one property segment: how much it charges for the
 * properties matched by its filters (`filters()`, e.g. a given property type
 * or economic destination). A Concept can own several rates that apply
 * simultaneously to different segments — that segmentation, not time, is the
 * main reason a Concept has more than one rate.
 *
 * The `applies_from/to_year` and `applies_from/to_month` window is optional,
 * exceptional config: most rates leave it unset (open-ended, always
 * applicable once created) and only set it for the rarer case where the
 * value itself needs to change mid-period.
 *
 * @property int $id
 * @property float $value The tax rate value
 * @property float|null $divisor A divisor for the rate, e.g., 100 for percentage rates
 * @property string|null $divisor_label
 * @property int|null $applies_from_year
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
    use AuditsChanges, HasFactory, InMonthRangeScope, InYearRangeScope;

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
