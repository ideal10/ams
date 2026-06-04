<?php

namespace App\Private\Models\Treasury;

use App\Traits\InYearScope;
use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Currency Unit Value
 *
 * @property int $id
 * @property float $value
 * @property int $applies_in_year
 * @property CurrencyUnit $currency_unit
 * @property int $currency_unit_id
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class CurrencyUnitValue extends Model
{
    use HasFactory, InYearScope, SoftDeletes, TrashedAttribute;

    protected $fillable = ['value', 'applies_in_year', 'currency_unit_id'];

    #[Scope]
    public function latest(Builder $query): void
    {
        $query->orderByDesc('applies_in_year');
    }

    public function currency_unit(): BelongsTo
    {
        return $this->belongsTo(CurrencyUnit::class);
    }
}
