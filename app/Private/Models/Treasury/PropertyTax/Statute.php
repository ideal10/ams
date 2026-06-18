<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Traits\InMonthRangeScope;
use App\Traits\InYearRangeScope;
use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Property Tax Statute
 *
 * @property int $id
 * @property string $name
 * @property int|null $applies_from_year
 * @property int|null $applies_to_year
 * @property int|null $applies_from_month
 * @property int|null $applies_to_month
 * @property float $administrative_charge
 * @property bool $has_incentive_discount_on_debt
 * @property int|null $interest_start_year
 * @property int|null $interest_start_month
 * @property int|null $due_date_offset
 * @property bool $round_to_thousands
 * @property bool $is_trashed
 * @property Collection<RateSetting> $rates
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Statute extends Model
{
    use HasFactory, InMonthRangeScope, InYearRangeScope, SoftDeletes, TrashedAttribute;

    protected $table = 'property_tax_statutes';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'has_incentive_discount_on_debt' => 'boolean',
            'round_to_thousands' => 'boolean',
            'due_date_offset' => 'integer',
        ];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(RateSetting::class, 'statute_id');
    }
}
