<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Money\Money;

/**
 * Property Record
 *
 * @property string $id
 * @property int|null $legacy_avaluo_id
 * @property int $fiscal_year
 * @property string $address
 * @property Money $appraisal_value
 * @property int $stratum
 * @property float|null $hectares
 * @property float|null $square_meters
 * @property float|null $built_area
 * @property float|null $rate_per_mille Effective property tax rate in per-mille (‰) terms; populated from tasa_por_mil on migration and cached from the matching rate setting on first calculation. See PropertyTaxCalculationContextResolver::resolve() for how this is weighed against configured concept rates (currently hotfixed to take priority when present — see the HOTFIX comment there).
 * @property Property $property The property associated with this record.
 * @property int $property_id
 * @property PropertyType|null $property_type The currently assigned type of property.
 * @property int|null $property_type_id
 * @property string $economic_destination_code The economic destination code received from IGAC.
 * @property EconomicDestination|null $economic_destination The currently assigned economic destination.
 * @property int|null $economic_destination_id
 * @property CarbonInterface|null $paid_at
 * @property CarbonInterface|null $settled_at When the debt ended without a payment (forgiveness, exoneration, exemption).
 * @property string|null $settled_by_type
 * @property string|null $settled_by_id
 * @property Model|null $settled_by The document that settled this record, see PropertyRecordSettlementService.
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyRecord extends Model
{
    use AuditsChanges, HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'fiscal_year',
        'address',
        'appraisal_value',
        'stratum',
        'hectares',
        'square_meters',
        'built_area',
        'property_type_id',
        'economic_destination_code',
        'economic_destination_id',
        'rate_per_mille',
        'paid_at',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'appraisal_value' => MoneyCast::class,
            'paid_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    /**
     * A property can hold several versions of the same fiscal year's record (IGAC re-issues, imported
     * history). Ordered by year, the newest version of each year comes first, by creation then by last
     * update, so `->get()->unique('fiscal_year')` keeps the version a calculation must use.
     */
    #[Scope]
    protected function newestVersionFirst(Builder $query): void
    {
        $query->orderBy('fiscal_year')
            ->orderByDesc('created_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');
    }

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

    /**
     * Records whose debt is still owed: neither paid nor settled.
     */
    #[Scope]
    protected function outstanding(Builder $query): void
    {
        $query->whereNull('paid_at')->whereNull('settled_at');
    }

    #[Scope]
    protected function latest(Builder $query): void
    {
        $query->orderByDesc('fiscal_year')->latest();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    public function property_type(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class, 'property_type_id');
    }

    public function economic_destination(): BelongsTo
    {
        return $this->belongsTo(EconomicDestination::class, 'economic_destination_id');
    }

    public function isOutstanding(): bool
    {
        return $this->paid_at === null && $this->settled_at === null;
    }

    public function settled_by(): MorphTo
    {
        return $this->morphTo('settled_by');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'record_id');
    }
}
