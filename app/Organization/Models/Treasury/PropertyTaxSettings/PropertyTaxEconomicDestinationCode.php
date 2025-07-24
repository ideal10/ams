<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Tax Economic Destination Code
 *
 * This model maps an external code to a property tax economic destination.
 *
 * @property int $id
 * @property string $code
 * @property \App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxEconomicDestination $economic_destination
 * @property int|null $economic_destination_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxEconomicDestinationCode extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['code', 'economic_destination_id'];

    #[Scope]
    protected function code(Builder $query, string $code): void
    {
        $query->where('code', $code);
    }

    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereNull('economic_destination_id');
    }

    public function economic_destination(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxEconomicDestination::class);
    }
}
