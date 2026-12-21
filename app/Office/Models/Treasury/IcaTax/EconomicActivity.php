<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Traits\HasActiveState;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A CIIU economic activity the entity taxes (legacy `codigosciiu`), with its
 * rates per mil by year.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property ActivityType $activity_type
 * @property string|null $section_code
 * @property string|null $division_code
 * @property string|null $group_code
 * @property string|null $ciiu_version
 * @property bool $is_active
 */
class EconomicActivity extends Model
{
    use AuditsChanges, HasActiveState, HasFactory;

    protected $table = 'ica_tax_economic_activities';

    protected $fillable = ['code', 'name', 'activity_type', 'section_code', 'division_code', 'group_code', 'ciiu_version', 'is_active'];

    protected function casts(): array
    {
        return [
            'activity_type' => ActivityType::class,
            'is_active' => 'boolean',
        ];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(EconomicActivityRate::class);
    }

    /**
     * The rate per mil in force for the fiscal year, or null when none is.
     */
    public function rateFor(int $fiscalYear): ?EconomicActivityRate
    {
        return $this->rates
            ->filter(fn (EconomicActivityRate $rate): bool => $rate->appliesTo($fiscalYear))
            ->sortByDesc('valid_from_year')
            ->first();
    }
}
