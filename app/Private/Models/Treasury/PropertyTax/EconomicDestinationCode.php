<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Economic Destination Code
 *
 * This model maps an external code to a property tax economic destination.
 *
 * @property int $id
 * @property string $code
 * @property EconomicDestination $destination
 * @property int|null $destination_id
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class EconomicDestinationCode extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'property_tax_economic_destination_codes';

    protected $fillable = ['code', 'destination_id'];

    #[Scope]
    protected function code(Builder $query, string $code): void
    {
        $query->where('code', $code);
    }

    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereNull('destination_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(EconomicDestination::class);
    }
}
