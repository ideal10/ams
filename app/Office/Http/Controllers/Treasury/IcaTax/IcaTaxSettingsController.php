<?php

namespace App\Office\Http\Controllers\Treasury\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\SanctionBase;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use App\Office\Models\Treasury\FiscalUnit;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\ConceptRate;
use App\Office\Models\Treasury\IcaTax\Discount;
use App\Office\Models\Treasury\IcaTax\DueDate;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\EconomicActivityRate;
use App\Office\Models\Treasury\IcaTax\SanctionRule;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use App\Office\Services\Treasury\IcaTax\LegacyIcaDefaults;
use App\Office\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dated rules ICA declarations are worked out with: year settings,
 * concepts and their rates, economic activities and their rates per mil,
 * sanction rules, due dates and discounts. A concept only takes part once
 * it is active and its Financiero accounts are confirmed.
 */
class IcaTaxSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('treasury/ica-tax/settings/Index', [
            'yearSettings' => YearSetting::query()->orderByDesc('fiscal_year')->get()->map(fn (YearSetting $setting) => [
                'id' => $setting->id,
                'fiscal_year' => $setting->fiscal_year,
                'round_activity_tax' => $setting->round_activity_tax,
                'interest_mode' => $setting->interest_mode->value,
                'interest_mode_label' => $setting->interest_mode->label(),
                'max_installments' => $setting->max_installments,
                'notes' => $setting->notes,
            ]),
            'concepts' => Concept::query()->with('rates')->orderBy('sort_order')->get()->map(fn (Concept $concept) => [
                'id' => $concept->id,
                'code' => $concept->code,
                'name' => $concept->name,
                'form_line' => $concept->form_line->value,
                'base' => $concept->base->label(),
                'financiero_code' => $concept->financiero_code,
                'discount_financiero_code' => $concept->discount_financiero_code,
                'interest_financiero_code' => $concept->interest_financiero_code,
                'applies_discount' => $concept->applies_discount,
                'applies_interest' => $concept->applies_interest,
                'is_active' => $concept->is_active,
                'confirmed_at' => $concept->financiero_account_confirmed_at === null ? null : LocalDate::at($concept->financiero_account_confirmed_at)->toDateTimeString(),
                'rates' => $concept->rates->sortByDesc('valid_from_year')->values()->map(fn (ConceptRate $rate) => [
                    'valid_from_year' => $rate->valid_from_year,
                    'valid_to_year' => $rate->valid_to_year,
                    'rate' => $rate->rate,
                    'divisor' => $rate->divisor,
                    'minimum_amount' => $rate->minimum_amount,
                    'maximum_amount' => $rate->maximum_amount,
                    'filters' => $rate->filters,
                ]),
            ]),
            'activities' => EconomicActivity::query()->with('rates')->orderBy('code')->get()->map(fn (EconomicActivity $activity) => [
                'id' => $activity->id,
                'code' => $activity->code,
                'name' => $activity->name,
                'activity_type' => $activity->activity_type->label(),
                'is_active' => $activity->is_active,
                'rates' => $activity->rates->sortByDesc('valid_from_year')->values()->map(fn (EconomicActivityRate $rate) => [
                    'valid_from_year' => $rate->valid_from_year,
                    'valid_to_year' => $rate->valid_to_year,
                    'rate_per_mil' => $rate->rate_per_mil,
                ]),
            ]),
            'sanctionRules' => SanctionRule::query()->orderBy('kind')->orderByDesc('valid_from_year')->get()->map(fn (SanctionRule $rule) => [
                'id' => $rule->id,
                'kind' => $rule->kind->label(),
                'name' => $rule->name,
                'valid_from_year' => $rule->valid_from_year,
                'valid_to_year' => $rule->valid_to_year,
                'base' => $rule->base->label(),
                'rate' => $rule->rate,
                'per_month' => $rule->per_month,
                'maximum_rate' => $rule->maximum_rate,
                'minimum_fiscal_units' => $rule->minimum_fiscal_units,
                'financiero_code' => $rule->financiero_code,
                'statute_reference' => $rule->statute_reference,
                'is_active' => $rule->is_active,
            ]),
            'dueDates' => DueDate::query()->orderByDesc('fiscal_year')->orderBy('form_type')->orderBy('period')->orderBy('last_digit_from')->get()->map(fn (DueDate $dueDate) => [
                'id' => $dueDate->id,
                'form_type' => $dueDate->form_type->label(),
                'fiscal_year' => $dueDate->fiscal_year,
                'period' => $dueDate->period,
                'last_digit_from' => $dueDate->last_digit_from,
                'last_digit_to' => $dueDate->last_digit_to,
                'due_on' => $dueDate->due_on->toDateString(),
            ]),
            'discounts' => Discount::query()->orderByDesc('fiscal_year')->orderBy('paid_until')->get()->map(fn (Discount $discount) => [
                'id' => $discount->id,
                'form_type' => $discount->form_type->label(),
                'fiscal_year' => $discount->fiscal_year,
                'paid_until' => $discount->paid_until->toDateString(),
                'percentage' => $discount->percentage,
                'statute_reference' => $discount->statute_reference,
            ]),
            'formTypes' => array_map(fn (FormType $type) => ['value' => $type->value, 'label' => $type->label()], FormType::cases()),
            'activityTypes' => array_map(fn (ActivityType $type) => ['value' => $type->value, 'label' => $type->label()], ActivityType::cases()),
            'interestModes' => array_map(fn (InterestMode $mode) => ['value' => $mode->value, 'label' => $mode->label()], InterestMode::cases()),
            'sanctionKinds' => array_map(fn (SanctionKind $kind) => ['value' => $kind->value, 'label' => $kind->label()], SanctionKind::cases()),
            'sanctionBases' => array_map(fn (SanctionBase $base) => ['value' => $base->value, 'label' => $base->label()], SanctionBase::cases()),
            'fiscalUnits' => FiscalUnit::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function upsertYearSetting(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'round_activity_tax' => ['boolean'],
            'interest_mode' => ['required', Rule::enum(InterestMode::class)],
            'max_installments' => ['required', 'integer', 'min:1', 'max:36'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        YearSetting::query()->updateOrCreate(['fiscal_year' => $data['fiscal_year']], $data);

        return back()->with('office.success', 'Parámetros del año guardados.');
    }

    /**
     * Creates or refreshes the concepts that reproduce Financiero's screen.
     * They stay inactive until each is confirmed.
     */
    public function installLegacyDefaults(Request $request, LegacyIcaDefaults $defaults): RedirectResponse
    {
        $data = $request->validate([
            'from_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'minimum_tax' => ['required', 'numeric', 'min:0'],
            'billboard_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fire_department_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_applies' => ['array'],
            'discount_applies.*' => ['boolean'],
        ], [], ['from_year' => 'año inicial', 'minimum_tax' => 'impuesto mínimo']);

        $defaults->install(
            (int) $data['from_year'],
            (string) $data['minimum_tax'],
            isset($data['billboard_percentage']) ? (string) $data['billboard_percentage'] : null,
            isset($data['fire_department_percentage']) ? (string) $data['fire_department_percentage'] : null,
            $data['discount_applies'] ?? [],
        );

        return back()->with('office.success', 'Conceptos de Financiero instalados. Actívelos cuando Financiero confirme sus cuentas.');
    }

    /**
     * Turns a concept on, confirming its Financiero accounts, or off.
     */
    public function toggleConcept(Request $request, Concept $concept): RedirectResponse
    {
        $concept->is_active = ! $concept->is_active;

        if ($concept->is_active && $concept->financiero_account_confirmed_at === null) {
            $concept->financiero_account_confirmed_at = now();
        }

        $concept->save();

        return back()->with('office.success', $concept->is_active ? 'Concepto activado.' : 'Concepto desactivado.');
    }

    public function storeActivity(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'name' => ['required', 'string', 'max:255'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'ciiu_version' => ['required', 'string', 'max:10'],
            'valid_from_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'rate_per_mil' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [], ['code' => 'código CIIU', 'name' => 'nombre', 'rate_per_mil' => 'tarifa por mil']);

        DB::transaction(function () use ($data): void {
            $activity = EconomicActivity::query()->firstOrCreate(
                ['code' => $data['code'], 'ciiu_version' => $data['ciiu_version']],
                ['name' => $data['name'], 'activity_type' => $data['activity_type'], 'is_active' => true],
            );
            $activity->rates()->updateOrCreate(['valid_from_year' => $data['valid_from_year']], ['rate_per_mil' => $data['rate_per_mil']]);
        });

        return back()->with('office.success', 'Actividad guardada.');
    }

    public function storeSanctionRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(SanctionKind::class)],
            'name' => ['required', 'string', 'max:255'],
            'valid_from_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'valid_to_year' => ['nullable', 'integer', 'gte:valid_from_year'],
            'base' => ['required', Rule::enum(SanctionBase::class)],
            'rate' => ['required', 'numeric', 'min:0'],
            'per_month' => ['boolean'],
            'maximum_rate' => ['nullable', 'numeric', 'min:0'],
            'fiscal_unit_id' => ['nullable', 'integer', Rule::exists('fiscal_units', 'id')],
            'minimum_fiscal_units' => ['nullable', 'numeric', 'min:0', 'required_with:fiscal_unit_id'],
            'financiero_code' => ['required', 'string', 'max:10'],
            'statute_reference' => ['nullable', 'string', 'max:255'],
        ]);

        SanctionRule::create([...$data, 'is_active' => true]);

        return back()->with('office.success', 'Sanción guardada.');
    }

    public function storeDueDate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'form_type' => ['required', Rule::enum(FormType::class)],
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'period' => ['nullable', 'integer', 'min:1', 'max:12'],
            'last_digit_from' => ['required', 'integer', 'min:0', 'max:9'],
            'last_digit_to' => ['required', 'integer', 'min:0', 'max:9', 'gte:last_digit_from'],
            'due_on' => ['required', 'date'],
        ]);

        DueDate::create($data);

        return back()->with('office.success', 'Fecha de vencimiento guardada.');
    }

    public function destroyDueDate(DueDate $dueDate): RedirectResponse
    {
        $dueDate->delete();

        return back()->with('office.success', 'Fecha de vencimiento eliminada.');
    }

    public function storeDiscount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'form_type' => ['required', Rule::enum(FormType::class)],
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'paid_until' => ['required', 'date'],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'statute_reference' => ['nullable', 'string', 'max:255'],
        ]);

        Discount::create($data);

        return back()->with('office.success', 'Descuento guardado.');
    }

    public function destroyDiscount(Discount $discount): RedirectResponse
    {
        $discount->delete();

        return back()->with('office.success', 'Descuento eliminado.');
    }
}
