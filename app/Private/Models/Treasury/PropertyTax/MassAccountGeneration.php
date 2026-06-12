<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyType;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Property Tax Mass Account Generation
 *
 * This model stores metadata for the mass generation of property tax accounts.
 *
 * @property string $id
 * @property string|null $name The name of the mass account generation.
 * @property string $state The state of the mass account generation, e.g., 'pending
 * @property float $minimum_debt Minimum debt required to generate accounts.
 * @property float $maximum_debt Maximum debt allowed to generate accounts.
 * @property int|null $from_year The starting fiscal year for account generation.
 * @property int|null $to_year The ending fiscal year for account generation.
 * @property Collection $property_types Collection of property types to filter accounts.
 * @property array $property_type_ids Array of property type ids to filter accounts.
 * @property string $path The path where the generated accounts will be stored.
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class MassAccountGeneration extends Model
{
    use HasFactory, HasUlids, InYearRangeScope, SoftDeletes;

    protected $table = 'property_tax_mass_account_generations';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->applies_from_year_column = 'from_year';
        $this->applies_to_year_column = 'to_year';
    }

    protected $fillable = [
        'name',
        'minimum_debt',
        'maximum_debt',
        'from_year',
        'to_year',
        'property_type_ids',
    ];

    protected function casts(): array
    {
        return ['property_type_ids' => 'array'];
    }

    protected function propertyTypes(): Attribute
    {
        return Attribute::make(
            get: fn () => collect($this->property_type_ids)->map(fn ($id) => PropertyType::find($id))
        );
    }
}
