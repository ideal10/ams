<?php

namespace App\Private\Models\Treasury\ICATax;

use App\Private\Casts\Treasury\MoneyCast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * ICA Tax Declaration Taxable Base
 *
 * Mirrors legacy `tesoindustria_gra` (the "Base Gravable" tab): the taxable
 * income roll-up a declaration's activity tax is calculated from.
 *
 * @property string $id
 * @property Money $gross_income Total ordinary and extraordinary income countrywide
 * @property Money $income_outside_municipality
 * @property Money $income_in_municipality Derived: gross_income - income_outside_municipality
 * @property Money $returns_rebates_discounts
 * @property Money $export_income
 * @property Money $fixed_asset_sales_income
 * @property Money $excluded_income
 * @property Money $exempt_income
 * @property Money $taxable_base Derived: income_in_municipality minus the five deductions above
 * @property float|null $installed_capacity_kw Declared installed power-generation capacity, when applicable
 * @property Money|null $energy_law_56_tax_value "Impuesto Ley 56 de 1981" (energy generation)
 * @property Declaration $declaration
 * @property string $declaration_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class DeclarationTaxableBase extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'ica_tax_declaration_taxable_bases';

    protected $fillable = [
        'gross_income',
        'income_outside_municipality',
        'income_in_municipality',
        'returns_rebates_discounts',
        'export_income',
        'fixed_asset_sales_income',
        'excluded_income',
        'exempt_income',
        'taxable_base',
        'installed_capacity_kw',
        'energy_law_56_tax_value',
        'declaration_id',
    ];

    protected function casts(): array
    {
        return [
            'gross_income' => MoneyCast::class,
            'income_outside_municipality' => MoneyCast::class,
            'income_in_municipality' => MoneyCast::class,
            'returns_rebates_discounts' => MoneyCast::class,
            'export_income' => MoneyCast::class,
            'fixed_asset_sales_income' => MoneyCast::class,
            'excluded_income' => MoneyCast::class,
            'exempt_income' => MoneyCast::class,
            'taxable_base' => MoneyCast::class,
            'energy_law_56_tax_value' => MoneyCast::class,
        ];
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class, 'declaration_id');
    }
}
