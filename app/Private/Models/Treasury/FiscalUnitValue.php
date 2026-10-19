<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Traits\HasActiveState;
use App\Traits\InYearScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fiscal Unit Value
 *
 * @property int $id
 * @property bool $is_active
 * @property float $value
 * @property int $applies_in_year
 * @property FiscalUnit $fiscal_unit
 * @property int $unit_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class FiscalUnitValue extends Model
{
    use AuditsChanges, HasActiveState, HasFactory, InYearScope;

    protected $table = 'fiscal_unit_values';

    protected $fillable = ['value', 'applies_in_year', 'unit_id'];

    #[Scope]
    public function latest(Builder $query): void
    {
        $query->orderByDesc('applies_in_year');
    }

    public function fiscal_unit(): BelongsTo
    {
        return $this->belongsTo(FiscalUnit::class, 'unit_id');
    }
}
