<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasIsTrashedAttribute;
use App\Traits\InYearScope;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Currency Unit Value
 *
 * @property int $id
 * @property float $value
 * @property int $applies_in_year
 * @property \App\Organization\Models\Treasury\CurrencyUnit $currency_unit
 * @property int $currency_unit_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CurrencyUnitValue extends Model
{
    use HasFactory, SoftDeletes, HasIsTrashedAttribute, InYearScope;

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
