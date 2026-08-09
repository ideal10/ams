<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Casts\Treasury\MoneyCast;
use App\Traits\HasActiveState;
use App\Traits\InMonthRangeScope;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Money\Money;

/**
 * Property Tax Statute
 *
 * @property int $id
 * @property bool $is_active
 * @property string $name
 * @property int|null $applies_from_year
 * @property int|null $applies_to_year
 * @property int|null $applies_from_month
 * @property int|null $applies_to_month
 * @property ?Money $administrative_charge
 * @property bool $has_incentive_discount_on_debt
 * @property int|null $interest_start_year
 * @property int|null $interest_start_month
 * @property int|null $due_date_offset
 * @property bool $round_to_thousands
 * @property Collection<RateSetting> $rates
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Statute extends Model
{
    use HasActiveState, HasFactory, InMonthRangeScope, InYearRangeScope;

    protected $table = 'property_tax_statutes';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'administrative_charge' => MoneyCast::class,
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
