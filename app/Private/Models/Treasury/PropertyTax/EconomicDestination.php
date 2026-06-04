<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Economic Destination
 *
 * @property int $id
 * @property string $name
 * @property Collection $codes
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class EconomicDestination extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'property_tax_economic_destinations';

    protected $fillable = ['name'];

    public function codes(): HasMany
    {
        return $this->hasMany(EconomicDestinationCode::class, 'destination_id');
    }
}
