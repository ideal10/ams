<?php

namespace App\Private\Models\Treasury;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\EconomicDestinationCode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Record
 *
 * @property string $id
 * @property int $fiscal_year
 * @property string $address
 * @property float $appraisal_value
 * @property int $stratum
 * @property float|null $hectares
 * @property float|null $square_meters
 * @property float|null $built_area
 * @property Property $property The property associated with this record.
 * @property int $property_id
 * @property PropertyType $property_type The type of property.
 * @property int $property_type_id
 * @property \App\Private\Models\Treasury\EconomicDestinationCode|null $economic_destination_code The economic destination code.
 * @property int|null $economic_destination_code_id
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyRecord extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'fiscal_year',
        'address',
        'appraisal_value',
        'stratum',
        'hectares',
        'square_meters',
        'built_area',
        'property_type_id',
        'economic_destination_code_id',
    ];

    protected $with = ['property_type', 'economic_destination_code'];

    #[Scope]
    protected function inYear(Builder $query, int $year): void
    {
        $query->where('fiscal_year', $year);
    }

    /**
     * @param  array<int>  $years
     */
    #[Scope]
    protected function years(Builder $query, array $years): void
    {
        $query->whereIn('fiscal_year', $years);
    }

    #[Scope]
    protected function latest(Builder $query): void
    {
        $query->orderByDesc('fiscal_year')
            ->orderByDesc('created_at');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function property_type(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function economic_destination_code(): BelongsTo
    {
        return $this->belongsTo(EconomicDestinationCode::class, 'economic_destination_code_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'record_id');
    }
}
