<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Economic Destination
 *
 * @property int $id
 * @property string $name
 * @property bool $is_trashed
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class EconomicDestination extends Model
{
    use AuditsChanges, HasFactory, SoftDeletes, TrashedAttribute;

    protected $table = 'property_tax_economic_destinations';

    protected $fillable = ['name'];
}
