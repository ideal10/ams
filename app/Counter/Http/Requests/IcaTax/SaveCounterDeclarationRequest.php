<?php

namespace App\Counter\Http\Requests\IcaTax;

use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Http\Requests\Treasury\IcaTax\SaveDeclarationRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The guided form a taxpayer fills on the Counter: the Office form's rules
 * less everything only staff may set. The taxpayer comes from the route
 * (after the representation check), AMS always calculates, and amounts
 * set by hand, discount or interest percentages and back-dated filing
 * dates are refused.
 */
class SaveCounterDeclarationRequest extends SaveDeclarationRequest
{
    /** Keys only staff may send. */
    private const array STAFF_ONLY = ['manual_amounts', 'overrides', 'discount_percentage', 'interest_percentage', 'filed_on', 'paid_on', 'taxpayer_id'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = collect(parent::rules())
            ->reject(fn (mixed $rule, string $key): bool => Str::startsWith($key, self::STAFF_ONLY))
            ->all();

        return [
            ...$rules,
            ...array_fill_keys(self::STAFF_ONLY, ['prohibited']),
            'calculation_mode' => ['required', Rule::in([CalculationMode::AUTOMATIC->value])],
            'installments' => ['nullable', 'integer', 'min:1', 'max:12'],
            'activities' => ['array', 'max:50'],
        ];
    }
}
