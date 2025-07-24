<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyType;

/**
 * Property Tax Mass Account Generation
 *
 * This model stores metadata for the mass generation of property tax accounts.
 *
 * @property int $id
 * @property string|null $name The name of the mass account generation.
 * @property string $state The state of the mass account generation, e.g., 'pending
 * @property float $minimum_debt Minimum debt required to generate accounts.
 * @property float $maximum_debt Maximum debt allowed to generate accounts.
 * @property int|null $from_year The starting fiscal year for account generation.
 * @property int|null $to_year The ending fiscal year for account generation.
 * @property \Illuminate\Support\Collection $property_types Collection of property types to filter accounts.
 * @property array $property_type_ids Array of property type ids to filter accounts.
 * @property string $path The path where the generated accounts will be stored.
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxMassAccountGeneration extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'minimum_debt',
        'maximum_debt',
        'from_year',
        'to_year',
        'property_type_ids'
    ];

    protected function casts(): array
    {
        return ['property_type_ids' => 'array'];
    }

    #[Scope]
    protected function inYearRange(Builder $query, int $year): void
    {
        $query
            ->where(function ($q) use ($year) {
                $q->whereNull('from_year')
                    ->orWhere('from_year', '<=', $year);
            })
            ->where(function ($q) use ($year) {
                $q->whereNull('to_year')
                    ->orWhere('to_year', '>=', $year);
            });
    }

    protected function propertyTypes(): Attribute
    {
        return Attribute::make(
            get: fn () => collect($this->property_type_ids)->map(fn ($id) => PropertyType::find($id))
        );
    }
}
