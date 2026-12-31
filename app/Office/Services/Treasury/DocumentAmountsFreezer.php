<?php

namespace App\Office\Services\Treasury;

use App\Enums\TenantFeature;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\AgreementLedger;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * Gives the documents issued before they kept their amounts per fiscal year
 * the ones they will be charged and booked with, while they can still be paid.
 *
 * The total is the one already printed, in the barcode and quoted by the
 * gateways: the exact amount rounded up. A document whose years cannot be told
 * in whole pesos that add up to it is left alone, for staff to annul and issue
 * again. Barcodes are not made again, since the paper is already out.
 */
class DocumentAmountsFreezer
{
    /** @var list<class-string<Invoice|AuthorizedInvoice|PersuasiveInvoice|Agreement>> */
    public const array DOCUMENTS = [Invoice::class, AuthorizedInvoice::class, PersuasiveInvoice::class, Agreement::class];

    public function __construct(
        private YearAmounts $yearAmounts,
        private FinancieroPostingRecorder $postings,
        private LedgerOutbox $outbox,
        private AgreementLedger $ledger,
    ) {}

    /**
     * The documents to freeze: not paid, not annulled and without amounts of
     * their own.
     *
     * @param  class-string<Invoice|AuthorizedInvoice|PersuasiveInvoice|Agreement>  $model
     * @return Builder<Invoice|AuthorizedInvoice|PersuasiveInvoice|Agreement>
     */
    public function open(string $model): Builder
    {
        return $model::query()->whereNull('paid_at')->whereNull('annulled_at')->whereNull('year_amounts');
    }

    /**
     * @param  bool  $dryRun  finds out whether it can be done, and changes nothing
     * @return bool false when it was paid, annulled or frozen meanwhile
     *
     * @throws PropertyTaxCalculationException when the document is left alone
     */
    public function freeze(Invoice|AuthorizedInvoice|PersuasiveInvoice|Agreement $document, bool $dryRun = false): bool
    {
        // What the ledger still has to record of the agreement goes first, as it was charged.
        if (! $dryRun && $document instanceof Agreement && TenantFeature::TreasuryLedger->active()) {
            $this->outbox->process(LedgerOutbox::stream($document));
        }

        return DB::transaction(function () use ($document, $dryRun): bool {
            $document = $this->open($document::class)->whereKey($document->getKey())->lockForUpdate()->first();

            if ($document === null) {
                return false;
            }

            $document->load(['assessments.details', 'assessments.record']);

            $document instanceof Agreement
                ? $this->freezeAgreement($document, $dryRun)
                : $this->freezeInvoice($document, $dryRun);

            return true;
        }, attempts: 3);
    }

    /**
     * @throws PropertyTaxCalculationException
     */
    private function freezeInvoice(Invoice|AuthorizedInvoice|PersuasiveInvoice $invoice, bool $dryRun): void
    {
        $total = MoneyFactory::ceilToMajorUnit($invoice->amount);
        $rows = $this->yearAmounts->allocate($invoice->assessments, $invoice->administrative_charge);

        $this->assertTotal($total, $rows);

        if ($dryRun) {
            return;
        }

        $charge = array_sum(array_map(intval(...), array_column($rows, 'administrative_charge')));

        $invoice->forceFill([
            'amount' => $total,
            'administrative_charge' => $charge === 0 ? null : $charge,
            'year_amounts' => $rows,
        ])->save();

        if (! $invoice instanceof PersuasiveInvoice) {
            $this->postings->sync($invoice);
        }
    }

    /**
     * An agreement keeps its total too. What its payments settled stays as
     * their vouchers told it, each concept rounded up alone, and the other
     * years are split so that everything adds up to the total. Of what is left
     * to pay, each installment is rounded up and the last takes the
     * difference, which is never in the taxpayer's disfavour.
     *
     * @throws PropertyTaxCalculationException
     */
    private function freezeAgreement(Agreement $agreement, bool $dryRun): void
    {
        $total = MoneyFactory::ceilToMajorUnit($agreement->total_amount);
        $received = $agreement->activePaidAmount();
        $rows = $received->isZero()
            ? $this->yearAmounts->allocate($agreement->assessments)
            : $this->partlyPaidRows($agreement, $total);

        $this->assertTotal($total, $rows);

        $installments = $this->installmentAmounts($agreement, $total->subtract($received));

        if ($dryRun) {
            return;
        }

        $agreement->forceFill(['total_amount' => $total, 'year_amounts' => $rows])->save();

        foreach ($installments as [$installment, $amount]) {
            $installment->forceFill(['amount' => $amount])->save();
        }

        if (TenantFeature::TreasuryLedger->active()) {
            // One that could not be recorded would be counted twice; the ledger must be repaired first.
            if (LedgerEvent::query()->unrecorded()->where('stream', LedgerOutbox::stream($agreement))->exists()) {
                throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.freeze_ledger_pending');
            }

            $this->ledger->adjust($agreement, $received);
        }
    }

    /**
     * @return list<array<string, int|string|null>>
     *
     * @throws PropertyTaxCalculationException
     */
    private function partlyPaidRows(Agreement $agreement, Money $total): array
    {
        $settledYears = $agreement->settledYears();
        [$settled, $owed] = $agreement->assessments->partition(fn (Assessment $assessment): bool => in_array((int) $assessment->fiscal_year, $settledYears, true));

        $settledRows = $this->yearAmounts->allocatePerDetail($settled);
        $rows = [
            ...$settledRows,
            ...$this->yearAmounts->allocate($owed, total: $total->subtract(YearAmounts::total($settledRows))),
        ];

        return array_values(collect($rows)->sortBy('fiscal_year')->all());
    }

    /**
     * @param  Money  $owed  what the installments left must add up to
     * @return list<array{AgreementInstallment, Money}> the amount of each installment not paid yet
     *
     * @throws PropertyTaxCalculationException when they do not add up to it but for the rounding
     */
    private function installmentAmounts(Agreement $agreement, Money $owed): array
    {
        $installments = $agreement->installments()
            ->whereNull('paid_at')
            ->withSum(['payments as covered_amount' => fn (Builder $payments) => $payments->whereNull('reversed_at')], 'property_tax_agreement_payment_installments.amount')
            ->orderBy('number')
            ->get();

        $amounts = [];
        $left = $owed;

        foreach ($installments as $installment) {
            $covered = MoneyFactory::fromDecimalString((string) ($installment->covered_amount ?? '0'));
            $unpaid = MoneyFactory::ceilToMajorUnit($installment->amount->subtract($covered));

            $left = $left->subtract($unpaid);
            $amounts[] = [$installment, $covered->roundToUnit(2, Money::ROUND_DOWN)->add($unpaid), $unpaid];
        }

        $last = array_key_last($amounts);
        $roundings = MoneyFactory::fromDecimalString((string) (count($amounts) + $agreement->payments()->whereNull('reversed_at')->count()));

        if ($last === null || $left->absolute()->greaterThan($roundings) || ! $amounts[$last][2]->add($left)->isPositive()) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.freeze_installments_mismatch', [
                'owed' => MoneyFactory::toDecimalString($owed),
                'installments' => MoneyFactory::toDecimalString($owed->subtract($left)),
            ]);
        }

        $amounts[$last][1] = $amounts[$last][1]->add($left);

        return array_map(fn (array $amount): array => [$amount[0], $amount[1]], $amounts);
    }

    /**
     * @param  list<array<string, int|string|null>>  $rows
     *
     * @throws PropertyTaxCalculationException
     */
    private function assertTotal(Money $total, array $rows): void
    {
        $years = YearAmounts::total($rows);

        if (! $years->equals($total)) {
            throw new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.freeze_total_mismatch', [
                'total' => MoneyFactory::toDecimalString($total),
                'years' => MoneyFactory::toDecimalString($years),
            ]);
        }
    }
}
