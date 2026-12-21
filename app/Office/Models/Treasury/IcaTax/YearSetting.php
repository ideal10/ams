<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * ICA settings that hold for one fiscal year: the legacy quirks that became
 * settings (`round_activity_tax` is Financiero's `actreondeoica`), how
 * interest is worked out and how many installments a declaration may have.
 *
 * @property int $id
 * @property int $fiscal_year
 * @property bool $round_activity_tax
 * @property InterestMode $interest_mode
 * @property int $max_installments
 * @property string|null $notes
 */
class YearSetting extends Model
{
    use AuditsChanges, HasFactory;

    protected $table = 'ica_tax_year_settings';

    protected $fillable = ['fiscal_year', 'round_activity_tax', 'interest_mode', 'max_installments', 'notes'];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'round_activity_tax' => 'boolean',
            'interest_mode' => InterestMode::class,
            'max_installments' => 'integer',
        ];
    }

    /**
     * The year's settings, or the latest earlier year's, or the defaults.
     */
    public static function forYear(int $fiscalYear): self
    {
        return self::query()->where('fiscal_year', '<=', $fiscalYear)->orderByDesc('fiscal_year')->first()
            ?? new self(['fiscal_year' => $fiscalYear, 'round_activity_tax' => false, 'interest_mode' => InterestMode::DAILY, 'max_installments' => 1]);
    }
}
