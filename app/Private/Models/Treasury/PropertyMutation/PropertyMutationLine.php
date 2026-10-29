<?php

namespace App\Private\Models\Treasury\PropertyMutation;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Money\Money;

/**
 * Property Mutation Line
 *
 * One cadastral code and fiscal year of a property mutation: what to cancel and,
 * unless it only cancels, the record values and owners to inscribe.
 *
 * @property string $id
 * @property string $mutation_id
 * @property int $position
 * @property PropertyMutationOperation $operation
 * @property string $cadastral_code
 * @property int $fiscal_year
 * @property string|null $property_id Null until the line's property exists
 * @property string|null $address
 * @property Money|null $appraisal_value
 * @property float|null $hectares
 * @property float|null $square_meters
 * @property float|null $built_area
 * @property int|null $stratum
 * @property float|null $rate_per_mille Given to the inscribed record as is; null lets the calculation resolve it from the concept rates
 * @property int|null $property_type_id
 * @property string|null $economic_destination_code
 * @property int|null $economic_destination_id
 * @property string|null $expected_record_id The record that was live when the line was last validated
 * @property CarbonInterface|null $expected_record_updated_at Its last update then; apply refuses if it changed
 * @property PropertyMutation $mutation
 * @property Property|null $property
 * @property Collection<int, PropertyMutationLineOwner> $owners
 * @property Collection<int, PropertyMutationEffect> $effects
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyMutationLine extends Model
{
    use AuditsChanges, HasFactory, HasUlids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'operation' => PropertyMutationOperation::class,
            'fiscal_year' => 'integer',
            'appraisal_value' => MoneyCast::class,
            'expected_record_updated_at' => 'datetime',
        ];
    }

    public function mutation(): BelongsTo
    {
        return $this->belongsTo(PropertyMutation::class, 'mutation_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    public function expected_record(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class, 'expected_record_id')->withTrashed();
    }

    public function property_type(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function economic_destination(): BelongsTo
    {
        return $this->belongsTo(EconomicDestination::class);
    }

    public function owners(): HasMany
    {
        return $this->hasMany(PropertyMutationLineOwner::class, 'line_id')->orderBy('order');
    }

    public function effects(): HasMany
    {
        return $this->hasMany(PropertyMutationEffect::class, 'line_id')->orderBy('id');
    }

    /**
     * The fingerprint is bookkeeping refreshed by every validation.
     *
     * @return list<string>
     */
    protected function auditIgnoredOnlyChanges(): array
    {
        return ['expected_record_id', 'expected_record_updated_at', 'updated_at'];
    }
}
