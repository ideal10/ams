<?php

namespace App\Counter\Http\Requests\IcaTax;

use App\Counter\Models\CounterUser;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Http\Requests\Treasury\IcaTax\SaveDeclarationRequest;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Treasury\IcaTax\IcaPortal;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
     * Answers 404 before the rules run, so their messages never tell a user
     * that a taxpayer or a declaration he does not represent exists.
     */
    public function authorize(IcaPortal $portal): bool
    {
        /** @var CounterUser $user */
        $user = $this->user('counter');
        $declaration = $this->route('declaration');
        $taxpayer = $this->route('taxpayer');

        abort_unless(match (true) {
            $declaration instanceof Declaration => $portal->canEdit($user, $declaration),
            $taxpayer instanceof Taxpayer => $portal->representation($user, $taxpayer) !== null,
            default => false,
        }, 404);

        return true;
    }

    /**
     * The checks across fields: what the form states as hints (rows 9 and 10,
     * the deductions, and repeated activities). The Office form keeps its own
     * behaviour.
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $amount = fn (int $line): string => (string) ($this->input("amounts.{$line}") ?: '0');
            $over = fn (string $larger, string $smaller): bool => bccomp($smaller, $larger, 2) === 1;

            if ($over($amount(8), $amount(9))) {
                $validator->errors()->add('amounts.9', 'El renglón 9 no puede ser mayor al renglón 8.');
            } else {
                $this->checkDeductions($validator, $amount);
            }

            $seen = [];

            foreach ((array) $this->input('activities', []) as $position => $row) {
                $id = $row['economic_activity_id'] ?? null;

                if ($id !== null && in_array((int) $id, $seen, true)) {
                    $validator->errors()->add("activities.{$position}.economic_activity_id", 'La actividad económica está repetida.');
                }

                $seen[] = (int) $id;
            }
        }];
    }

    /**
     * @param  callable(int): string  $amount
     */
    private function checkDeductions(Validator $validator, callable $amount): void
    {
        $inMunicipality = bcsub($amount(8), $amount(9), 2);
        $deductions = array_reduce([11, 12, 13, 14, 15], fn (string $carry, int $line): string => bcadd($carry, $amount($line), 2), '0');

        if (bccomp($deductions, $inMunicipality, 2) === 1) {
            $validator->errors()->add('amounts.16', 'Las deducciones no pueden ser mayores al renglón 10.');
        }
    }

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
