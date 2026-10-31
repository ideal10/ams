<?php

namespace App\Private\Models\Treasury\ICATax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Enums\Treasury\ICATax\DeclarationCalculationMode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Money\Money;

/**
 * ICA Tax Declaration
 *
 * Mirrors legacy `tesoindustria`. AMS has no local Taxpayer model — the
 * declared taxpayer is referenced by identification number only and
 * resolved live via FinancieroTaxpayer.
 *
 * @property string $id
 * @property int $fiscal_year
 * @property string $taxpayer_identification_number
 * @property DeclarationCalculationMode $calculation_mode
 * @property Money|null $industria_tax_value Total ICA tax ("industria y comercio")
 * @property Money|null $billboard_tax_value "Avisos y tableros" surtax
 * @property Money|null $additional_financial_units_value Additional financial-sector commercial units surcharge
 * @property Money|null $fire_department_surcharge_value "Sobretasa bomberil"
 * @property Money|null $security_surcharge_value "Sobretasa de seguridad" (Ley 1421 de 2011)
 * @property Money|null $total_tax_due Total tax charge before exemptions/withholdings
 * @property Money|null $exemption_value
 * @property Money|null $withholdings_value
 * @property Money|null $self_withholdings_value
 * @property Money|null $prior_year_advance_value
 * @property Money|null $next_year_advance_value
 * @property Money|null $sanctions_value
 * @property Money|null $prior_favor_balance_value
 * @property Money|null $total_balance_due
 * @property Money|null $total_favor_balance
 * @property Money|null $amount_to_pay
 * @property float|null $discount_percentage The prompt-payment discount %, entered directly on the declaration (legacy `id36p`)
 * @property Money|null $prompt_payment_discount_value
 * @property float|null $interest_percentage The late-payment interest %, entered directly on the declaration (legacy `id37p`)
 * @property Money|null $late_payment_interest_value
 * @property Money|null $total_payable
 * @property Money|null $voluntary_payment_value
 * @property Money|null $total Grand total, including the voluntary payment
 * @property bool $minimum_wage_floor_applied Whether the municipal minimum floor overrode the calculated industria value
 * @property string|null $legacy_declaration_id
 * @property DeclarationTaxableBase|null $taxableBase
 * @property Collection<int, DeclarationActivityDetail> $activityDetails
 * @property Collection<int, DeclarationSanction> $sanctions
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Declaration extends Model
{
    use AuditsChanges, HasFactory, HasUlids, SoftDeletes;

    protected $table = 'ica_tax_declarations';

    protected $fillable = [
        'fiscal_year',
        'taxpayer_identification_number',
        'calculation_mode',
        'industria_tax_value',
        'billboard_tax_value',
        'additional_financial_units_value',
        'fire_department_surcharge_value',
        'security_surcharge_value',
        'total_tax_due',
        'exemption_value',
        'withholdings_value',
        'self_withholdings_value',
        'prior_year_advance_value',
        'next_year_advance_value',
        'sanctions_value',
        'prior_favor_balance_value',
        'total_balance_due',
        'total_favor_balance',
        'amount_to_pay',
        'discount_percentage',
        'prompt_payment_discount_value',
        'interest_percentage',
        'late_payment_interest_value',
        'total_payable',
        'voluntary_payment_value',
        'total',
        'minimum_wage_floor_applied',
        'legacy_declaration_id',
    ];

    protected function casts(): array
    {
        return [
            'calculation_mode' => DeclarationCalculationMode::class,
            'minimum_wage_floor_applied' => 'boolean',
            'industria_tax_value' => MoneyCast::class,
            'billboard_tax_value' => MoneyCast::class,
            'additional_financial_units_value' => MoneyCast::class,
            'fire_department_surcharge_value' => MoneyCast::class,
            'security_surcharge_value' => MoneyCast::class,
            'total_tax_due' => MoneyCast::class,
            'exemption_value' => MoneyCast::class,
            'withholdings_value' => MoneyCast::class,
            'self_withholdings_value' => MoneyCast::class,
            'prior_year_advance_value' => MoneyCast::class,
            'next_year_advance_value' => MoneyCast::class,
            'sanctions_value' => MoneyCast::class,
            'prior_favor_balance_value' => MoneyCast::class,
            'total_balance_due' => MoneyCast::class,
            'total_favor_balance' => MoneyCast::class,
            'amount_to_pay' => MoneyCast::class,
            'prompt_payment_discount_value' => MoneyCast::class,
            'late_payment_interest_value' => MoneyCast::class,
            'total_payable' => MoneyCast::class,
            'voluntary_payment_value' => MoneyCast::class,
            'total' => MoneyCast::class,
        ];
    }

    #[Scope]
    protected function inYear(Builder $query, int $year): void
    {
        $query->where('ica_tax_declarations.fiscal_year', $year);
    }

    #[Scope]
    protected function forTaxpayer(Builder $query, string $identificationNumber): void
    {
        $query->where('ica_tax_declarations.taxpayer_identification_number', $identificationNumber);
    }

    public function taxableBase(): HasOne
    {
        return $this->hasOne(DeclarationTaxableBase::class, 'declaration_id');
    }

    public function activityDetails(): HasMany
    {
        return $this->hasMany(DeclarationActivityDetail::class, 'declaration_id');
    }

    public function sanctions(): HasMany
    {
        return $this->hasMany(DeclarationSanction::class, 'declaration_id');
    }
}
