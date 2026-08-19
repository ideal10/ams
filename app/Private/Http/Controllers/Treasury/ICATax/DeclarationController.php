<?php

namespace App\Private\Http\Controllers\Treasury\ICATax;

use App\Http\Controllers\Controller;
use App\Private\Calculators\Treasury\ICATax\ActivityInput;
use App\Private\Calculators\Treasury\ICATax\CalculationContext;
use App\Private\Calculators\Treasury\ICATax\ManualDeclarationValues;
use App\Private\Calculators\Treasury\ICATax\RateApplicability;
use App\Private\Calculators\Treasury\ICATax\SanctionInput;
use App\Private\Calculators\Treasury\ICATax\TaxableBaseInput;
use App\Private\Enums\Treasury\ICATax\DeclarationCalculationMode;
use App\Private\Models\Treasury\ICATax\Concept;
use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
use App\Private\Models\Treasury\ICATax\Sanction;
use App\Private\Services\Treasury\ICATaxCalculationService;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Money\Money;

class DeclarationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/ica-tax/declarations';

    protected const ROUTE_PREFIX = 'private.treasury.ica_tax.declarations';

    public function __construct(
        protected ICATaxCalculationService $calculationService,
    ) {}

    public function index(): Response
    {
        $filterYear = request('year');
        $filterTaxpayer = request('taxpayer');

        $declarations = Declaration::query()
            ->when($filterYear, fn ($q) => $q->where('fiscal_year', $filterYear))
            ->when($filterTaxpayer, fn ($q) => $q->forTaxpayer($filterTaxpayer))
            ->orderByDesc('fiscal_year')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['declarations' => $declarations]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'economicActivities' => EconomicActivity::query()->active()->orderBy('code')->get(),
            'sanctions' => Sanction::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRequest($request);

        $declaration = $this->calculationService->calculateAndPersist(
            $this->contextFromRequest($validated),
        );

        return to_route(static::ROUTE_PREFIX.'.show', $declaration)
            ->with('private.success', 'Declaración liquidada correctamente.');
    }

    public function show(Declaration $declaration): Response
    {
        $declaration->load('taxableBase', 'activityDetails.economicActivity', 'sanctions.sanction');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', ['declaration' => $declaration]);
    }

    private function validateRequest(Request $request): array
    {
        return $request->validate([
            'fiscal_year' => 'required|integer|min:2000|max:2100',
            'taxpayer_identification_number' => 'required|string|max:255',
            'calculation_mode' => 'required|string|in:automatic,manual',
            'minimum_wage_floor' => 'required|numeric|min:0',

            'taxable_base' => 'required_if:calculation_mode,automatic|array',
            'taxable_base.gross_income' => 'required_if:calculation_mode,automatic|numeric|min:0',
            'taxable_base.income_outside_municipality' => 'nullable|numeric|min:0',
            'taxable_base.returns_rebates_discounts' => 'nullable|numeric|min:0',
            'taxable_base.export_income' => 'nullable|numeric|min:0',
            'taxable_base.fixed_asset_sales_income' => 'nullable|numeric|min:0',
            'taxable_base.excluded_income' => 'nullable|numeric|min:0',
            'taxable_base.exempt_income' => 'nullable|numeric|min:0',
            'taxable_base.installed_capacity_kw' => 'nullable|numeric|min:0',
            'taxable_base.energy_law_56_tax_value' => 'nullable|numeric|min:0',

            'activities' => 'required_if:calculation_mode,automatic|array',
            'activities.*.economic_activity_id' => 'required|integer|exists:ica_tax_economic_activities,id',
            'activities.*.income' => 'required|numeric|min:0',

            'billboard_enabled' => 'boolean',
            'fire_department_enabled' => 'boolean',

            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount_industria' => 'boolean',
            'discount_billboard' => 'boolean',
            'discount_fire_department' => 'boolean',

            'interest_percentage' => 'nullable|numeric|min:0|max:100',
            'interest_industria' => 'boolean',
            'interest_billboard' => 'boolean',
            'interest_fire_department' => 'boolean',

            'sanctions' => 'array',
            'sanctions.*.sanction_id' => 'required|integer|exists:ica_tax_sanctions,id',
            'sanctions.*.value' => 'required|numeric|min:0',

            'additional_financial_units_value' => 'nullable|numeric|min:0',
            'security_surcharge_value' => 'nullable|numeric|min:0',
            'exemption_value' => 'nullable|numeric|min:0',
            'withholdings_value' => 'nullable|numeric|min:0',
            'self_withholdings_value' => 'nullable|numeric|min:0',
            'prior_year_advance_value' => 'nullable|numeric|min:0',
            'next_year_advance_value' => 'nullable|numeric|min:0',
            'prior_favor_balance_value' => 'nullable|numeric|min:0',
            'voluntary_payment_value' => 'nullable|numeric|min:0',

            'manual_values' => 'required_if:calculation_mode,manual|array',
            'manual_values.industria_value' => 'required_if:calculation_mode,manual|numeric|min:0',
            'manual_values.billboard_value' => 'nullable|numeric|min:0',
            'manual_values.fire_department_value' => 'nullable|numeric|min:0',
            'manual_values.sanctions_value' => 'nullable|numeric|min:0',
            'manual_values.interest_value' => 'nullable|numeric|min:0',
        ]);
    }

    private function contextFromRequest(array $data): CalculationContext
    {
        $fiscalYear = (int) $data['fiscal_year'];
        $mode = DeclarationCalculationMode::from($data['calculation_mode']);
        $automatic = $mode === DeclarationCalculationMode::AUTOMATIC;

        $activities = $automatic
            ? collect($data['activities'])
                ->map(fn (array $row) => new ActivityInput(
                    economicActivity: EconomicActivity::findOrFail($row['economic_activity_id']),
                    declaredIncome: $this->money($row['income']),
                    rate: (float) EconomicActivity::findOrFail($row['economic_activity_id'])->rate,
                ))
                ->all()
            : [];

        $sanctions = collect($data['sanctions'] ?? [])
            ->map(fn (array $row) => new SanctionInput(
                sanction: Sanction::findOrFail($row['sanction_id']),
                value: $this->money($row['value']),
            ))
            ->all();

        return new CalculationContext(
            fiscalYear: $fiscalYear,
            taxpayerIdentificationNumber: $data['taxpayer_identification_number'],
            calculationMode: $mode,
            taxableBase: $automatic ? $this->taxableBaseInputFromRequest($data['taxable_base']) : null,
            activities: $activities,
            minimumWageFloor: $this->money($data['minimum_wage_floor']),
            billboardConcept: Concept::query()->where('type', 'billboard')->inYearRange($fiscalYear)->orderByDesc('applies_from_year')->first(),
            billboardEnabled: (bool) ($data['billboard_enabled'] ?? false),
            fireDepartmentConcept: Concept::query()->where('type', 'fire_department')->inYearRange($fiscalYear)->orderByDesc('applies_from_year')->first(),
            fireDepartmentEnabled: (bool) ($data['fire_department_enabled'] ?? false),
            discount: new RateApplicability(
                industria: (bool) ($data['discount_industria'] ?? false),
                billboard: (bool) ($data['discount_billboard'] ?? false),
                fireDepartment: (bool) ($data['discount_fire_department'] ?? false),
                percentage: isset($data['discount_percentage']) ? (float) $data['discount_percentage'] : null,
            ),
            interest: new RateApplicability(
                industria: (bool) ($data['interest_industria'] ?? false),
                billboard: (bool) ($data['interest_billboard'] ?? false),
                fireDepartment: (bool) ($data['interest_fire_department'] ?? false),
                percentage: isset($data['interest_percentage']) ? (float) $data['interest_percentage'] : null,
            ),
            sanctions: $sanctions,
            additionalFinancialUnitsValue: $this->money($data['additional_financial_units_value'] ?? 0),
            securitySurchargeValue: $this->money($data['security_surcharge_value'] ?? 0),
            exemptionValue: $this->money($data['exemption_value'] ?? 0),
            withholdingsValue: $this->money($data['withholdings_value'] ?? 0),
            selfWithholdingsValue: $this->money($data['self_withholdings_value'] ?? 0),
            priorYearAdvanceValue: $this->money($data['prior_year_advance_value'] ?? 0),
            nextYearAdvanceValue: $this->money($data['next_year_advance_value'] ?? 0),
            priorFavorBalanceValue: $this->money($data['prior_favor_balance_value'] ?? 0),
            voluntaryPaymentValue: $this->money($data['voluntary_payment_value'] ?? 0),
            manualValues: $automatic ? null : new ManualDeclarationValues(
                industriaValue: $this->money($data['manual_values']['industria_value']),
                billboardValue: $this->money($data['manual_values']['billboard_value'] ?? 0),
                fireDepartmentValue: $this->money($data['manual_values']['fire_department_value'] ?? 0),
                sanctionsValue: $this->money($data['manual_values']['sanctions_value'] ?? 0),
                interestValue: $this->money($data['manual_values']['interest_value'] ?? 0),
            ),
        );
    }

    private function taxableBaseInputFromRequest(array $data): TaxableBaseInput
    {
        return new TaxableBaseInput(
            grossIncome: $this->money($data['gross_income']),
            incomeOutsideMunicipality: $this->money($data['income_outside_municipality'] ?? 0),
            returnsRebatesDiscounts: $this->money($data['returns_rebates_discounts'] ?? 0),
            exportIncome: $this->money($data['export_income'] ?? 0),
            fixedAssetSalesIncome: $this->money($data['fixed_asset_sales_income'] ?? 0),
            excludedIncome: $this->money($data['excluded_income'] ?? 0),
            exemptIncome: $this->money($data['exempt_income'] ?? 0),
            installedCapacityKw: isset($data['installed_capacity_kw']) ? (float) $data['installed_capacity_kw'] : null,
            energyLaw56TaxValue: isset($data['energy_law_56_tax_value']) ? $this->money($data['energy_law_56_tax_value']) : null,
        );
    }

    private function money(int|float|string $amount): Money
    {
        return MoneyFactory::fromDecimalString((string) $amount);
    }
}
