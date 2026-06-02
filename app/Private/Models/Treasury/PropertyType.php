<?php

namespace App\Private\Models\Treasury;

use App\Private\Models\Treasury\PropertyTax\RateSetting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Property Type
 *
 * @property int $id
 * @property string $name
 * @property string $code
 * @property \Illuminate\Database\Eloquent\Collection $tax_rate_settings
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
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
