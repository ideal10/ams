<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPostingReceipt;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPostingVoid;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Builds the messages that book what AMS's ICA does in Financiero's
 * Contabilidad: a declaration's accrual, a correction's adjustment, a slip's
 * receipt, and the void of any of them. Amounts go per Financiero concept code. Financiero refuses
 * entries that do not balance or fall in a closed period.
 */
class FinancieroIcaTaxPosting
{
    /**
     * @param  string  $postingKey  the posting's idempotency key
     * @param  string|null  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     */
    public function declaration(Declaration $declaration, string $postingKey, ?string $userDocument = null): IcaTaxPosting
    {
        $replaced = $declaration->replaces;
        $lines = $this->components($declaration, 1);
        $rounding = $declaration->rounding_adjustment;
        $favor = $declaration->favor_balance;
        $total = $declaration->total_payable;

        if ($replaced !== null) {
            $lines = [...$lines, ...$this->components($replaced, -1)];
            $rounding = $rounding->subtract($replaced->rounding_adjustment);
            $favor = $favor->subtract($replaced->favor_balance);
            $total = $total->subtract($replaced->total_payable);
        }

        return new IcaTaxPosting(
            postingKey: $postingKey,
            operation: $replaced === null ? IcaTaxPosting::ACCRUAL : IcaTaxPosting::ADJUSTMENT,
            date: $declaration->filed_on->toDateString(),
            tercero: $declaration->taxpayer_identification,
            declaration: $this->identify($declaration),
            replacesNumber: $replaced?->number,
            lines: $this->byCode($lines),
            roundingAdjustment: MoneyFactory::toDecimalString($rounding),
            favorBalance: MoneyFactory::toDecimalString($favor),
            total: MoneyFactory::toDecimalString($total),
            userDocument: $userDocument,
        );
    }

    /**
     * Undoes what a declaration booked, or the receipt of a slip, whose budget
     * lines Financiero keeps.
     *
     * @param  string  $reversesPostingKey  the key of the posting it undoes
     * @param  string  $date  the day it was undone, as `Y-m-d`
     */
    public function void(Declaration|PaymentSlip $document, string $postingKey, string $reversesPostingKey, string $date, ?string $userDocument = null): IcaTaxPostingVoid
    {
        $declaration = $document instanceof PaymentSlip ? $document->declaration : $document;

        return new IcaTaxPostingVoid(
            postingKey: $postingKey,
            operation: 'void',
            date: $date,
            tercero: $declaration->taxpayer_identification,
            declaration: $this->identify($declaration),
            reversesPostingKey: $reversesPostingKey,
            reason: $document instanceof PaymentSlip ? null : $document->void_reason,
            userDocument: $userDocument,
        );
    }

    public function receipt(PaymentSlip $slip, string $postingKey, ?string $userDocument = null): IcaTaxPostingReceipt
    {
        $declaration = $slip->declaration;

        return new IcaTaxPostingReceipt(
            postingKey: $postingKey,
            operation: 'receipt',
            // The day it was paid, which the column keeps with no hour.
            date: $slip->paid_at->toDateString(),
            tercero: $declaration->taxpayer_identification,
            declaration: $this->identify($declaration),
            slip: ['number' => $slip->number, 'installment' => $slip->installment],
            debitAccount: EntitySetting::current()->bank_account,
            lines: $this->byCode(array_map(fn (array $row): array => [
                'code' => $row['concept_code'],
                'amount' => MoneyFactory::fromDecimalString($row['amount']),
                'label' => $row['kind'] === 'interest' ? 'Intereses' : 'Industria y comercio',
            ], $slip->breakdown)),
            roundingAdjustment: '0.00',
            total: MoneyFactory::toDecimalString($slip->total),
            userDocument: $userDocument,
        );
    }

    /**
     * @return array{number: int|null, version: int, form_type: string, fiscal_year: int, period: int|null, income_code: string}
     */
    private function identify(Declaration $declaration): array
    {
        return [
            'number' => $declaration->number,
            'version' => $declaration->version,
            'form_type' => $declaration->form_type->value,
            'fiscal_year' => $declaration->fiscal_year,
            'period' => $declaration->period,
            'income_code' => $declaration->activity_type->financieroIncomeCode(),
        ];
    }

    /**
     * @return list<array{code: string|null, amount: Money, label: string}>
     */
    private function components(Declaration $declaration, int $sign): array
    {
        return array_map(fn (array $component): array => [
            'code' => $component['financiero_code'],
            'amount' => $sign > 0 ? MoneyFactory::fromDecimalString($component['amount']) : MoneyFactory::fromDecimalString($component['amount'])->negative(),
            'label' => $component['label'],
        ], $declaration->posting_components ?? []);
    }

    /**
     * Amounts added up per concept code, leaving out those that net to zero.
     * A line with no code keeps a null code: Financiero refuses it, as an
     * accountant must first name the concept it books to.
     *
     * @param  list<array{code: string|null, amount: Money, label: string}>  $lines
     * @return list<array{code: string|null, amount: string, label: string}>
     */
    private function byCode(array $lines): array
    {
        $grouped = [];

        foreach ($lines as $line) {
            $key = $line['code'] ?? '?'.$line['label'];
            $grouped[$key] = [
                'code' => $line['code'],
                'amount' => isset($grouped[$key]) ? $grouped[$key]['amount']->add($line['amount']) : $line['amount'],
                'label' => $grouped[$key]['label'] ?? $line['label'],
            ];
        }

        return array_values(array_map(fn (array $line): array => [...$line, 'amount' => MoneyFactory::toDecimalString($line['amount'])], array_filter($grouped, fn (array $line): bool => ! $line['amount']->isZero())));
    }
}
