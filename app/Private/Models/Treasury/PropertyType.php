<?php

namespace App\Private\Models\Treasury;

use App\Private\Models\Treasury\PropertyTax\RateSetting;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Type
 *
 * @property int $id
 * @property string $name
 * @property string $code
 * @property Collection $tax_rate_settings
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyType extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'code'];

    #[Scope]
    protected function ofCode(Builder $query, string $code): void
    {
        $query->where('code', $code);
    }

    public function tax_rate_settings(): HasMany
    {
        return $this->hasMany(RateSetting::class);
    }
}
