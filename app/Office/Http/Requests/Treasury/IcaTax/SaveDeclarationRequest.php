<?php

namespace App\Office\Http\Requests\Treasury\IcaTax;

use App\Office\Calculators\Treasury\IcaTax\ActivityInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\TaxpayerProfile;
use App\Office\Calculators\Treasury\IcaTax\WithholdingInput;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The dense ICA form: what staff type from the taxpayer's paper return.
 * Lines are sent by number (`amounts.8`, `overrides.20.amount`), as on the
 * form; activities by economic activity id with their income.
 */
class SaveDeclarationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->routeIs('*.store', '*.preview');
        $money = ['nullable', 'numeric', 'min:0', 'max:999999999999999'];

        return [
            'taxpayer_id' => [$creating ? 'required' : 'prohibited', 'string', Rule::exists('ica_tax_taxpayers', 'id')],
            'form_type' => [$creating ? 'required' : 'prohibited', Rule::enum(FormType::class)->only(FormType::fileable())],
            'fiscal_year' => [$creating ? 'required' : 'prohibited', 'integer', 'min:2000', 'max:'.LocalDate::at()->year],
            'period' => ['nullable', 'integer', 'min:1', 'max:12'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'calculation_mode' => ['required', Rule::enum(CalculationMode::class)],
            'installments' => ['nullable', 'integer', 'min:1', 'max:36'],
            'filed_on' => ['nullable', 'date', 'before_or_equal:'.LocalDate::today()],
            'paid_on' => ['nullable', 'date'],
            'amounts' => ['array:'.implode(',', array_map(fn (FormLine $line): int => $line->value, FormLine::inputs()))],
            ...collect(FormLine::inputs())->mapWithKeys(fn (FormLine $line) => ["amounts.{$line->value}" => $money])->all(),
            'manual_amounts' => ['array:'.implode(',', array_map(fn (FormLine $line): int => $line->value, FormLine::conceptLines()))],
            ...collect(FormLine::conceptLines())->mapWithKeys(fn (FormLine $line) => ["manual_amounts.{$line->value}" => $money])->all(),
            'activities' => ['array'],
            'activities.*.economic_activity_id' => ['required', 'integer', Rule::exists('ica_tax_economic_activities', 'id')],
            'activities.*.income' => ['required', 'numeric', 'min:0', 'max:999999999999999'],
            'financial_units' => ['nullable', 'integer', 'min:0'],
            'overrides' => ['array:'.implode(',', array_map(fn (FormLine $line): int => $line->value, FormLine::overridable()))],
            'overrides.*.amount' => ['required', 'numeric', 'min:0'],
            'overrides.*.reason' => ['required', 'string', 'max:500'],
            'discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'interest_percentage' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'withholdings' => ['array', 'max:5000'],
            'withholdings.*.identification' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-\s]+$/'],
            'withholdings.*.name' => ['required', 'string', 'max:255'],
            'withholdings.*.base' => $money,
            'withholdings.*.rate_per_mil' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'withholdings.*.amount' => ['nullable', 'required_without_all:withholdings.*.base,withholdings.*.rate_per_mil', ...$money],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'taxpayer_id' => 'contribuyente',
            'form_type' => 'formulario',
            'fiscal_year' => 'año gravable',
            'period' => 'periodo',
            'activity_type' => 'tipo de actividad',
            'calculation_mode' => 'modo de cálculo',
            'installments' => 'cuotas',
            'filed_on' => 'fecha de presentación',
            'paid_on' => 'fecha de pago',
            'overrides.*.reason' => 'motivo del ajuste',
            'withholdings.*.identification' => 'identificación del retenido',
            'withholdings.*.name' => 'nombre del retenido',
            'withholdings.*.amount' => 'valor retenido',
        ];
    }

    public function activityType(): ActivityType
    {
        return ActivityType::from($this->validated('activity_type'));
    }

    public function installments(): int
    {
        return (int) ($this->validated('installments') ?? 1);
    }

    public function toInput(TaxpayerProfile $profile, int $fiscalYear): DeclarationInput
    {
        $data = $this->validated();
        $money = fn (array $values): array => collect($values)
            ->filter(fn ($value): bool => $value !== null && $value !== '')
            ->map(fn ($value) => MoneyFactory::fromDecimalString((string) $value))
            ->all();
        $activities = EconomicActivity::query()->with('rates')->findMany(collect($data['activities'] ?? [])->pluck('economic_activity_id'))->keyBy('id');

        return new DeclarationInput(
            CalculationMode::from($data['calculation_mode']),
            $profile,
            CarbonImmutable::parse($data['filed_on'] ?? LocalDate::today()),
            amounts: $money($data['amounts'] ?? []),
            activities: array_values(array_map(function (array $row) use ($activities, $fiscalYear): ActivityInput {
                $activity = $activities[$row['economic_activity_id']];

                return new ActivityInput(
                    $activity->code,
                    $activity->name,
                    (string) ($activity->rateFor($fiscalYear)?->rate_per_mil ?? '0'),
                    MoneyFactory::fromDecimalString((string) $row['income']),
                    $activity->id,
                );
            }, $data['activities'] ?? [])),
            financialUnits: (int) ($data['financial_units'] ?? 0),
            manualAmounts: $money($data['manual_amounts'] ?? []),
            overrides: collect($data['overrides'] ?? [])
                ->map(fn (array $override): array => ['amount' => MoneyFactory::fromDecimalString((string) $override['amount']), 'reason' => $override['reason']])
                ->all(),
            discountPercentage: isset($data['discount_percentage']) ? (string) $data['discount_percentage'] : null,
            interestPercentage: isset($data['interest_percentage']) ? (string) $data['interest_percentage'] : null,
            paidOn: isset($data['paid_on']) ? CarbonImmutable::parse($data['paid_on']) : null,
            withholdings: array_values(array_map(fn (array $row): WithholdingInput => WithholdingInput::fromArray([
                'identification' => $row['identification'],
                'name' => $row['name'],
                'amount' => $row['amount'] ?? null,
                'base' => $row['base'] ?? null,
                'rate_per_mil' => isset($row['rate_per_mil']) ? (string) $row['rate_per_mil'] : null,
            ]), $data['withholdings'] ?? [])),
        );
    }
}
