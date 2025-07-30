<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Property Tax Economic Destination
 *
 * @property int $id
 * @property string $name
 * @property \Illuminate\Database\Eloquent\Collection $codes
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxEconomicDestination extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name'];

    public function codes(): HasMany
    {
        return $this->hasMany(PropertyTaxEconomicDestinationCode::class, 'destination_id');
    }
}
