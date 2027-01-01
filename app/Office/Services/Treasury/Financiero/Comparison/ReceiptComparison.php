<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Enums\Treasury\FinancieroDifferenceKind;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * The cash receipts of property tax of Financiero against the payments of
 * AMS, and the documents paid twice. The receipts of what AMS books are left
 * to `BookingComparison`.
 */
class ReceiptComparison extends Comparison
{
    private const string TYPE = 'payment_receipt';

    /** State of a receipt that was not annulled. */
    private const string STANDING = 'S';

    public function kinds(): array
    {
        return [
            FinancieroDifferenceKind::RECEIPT_UNKNOWN_TO_AMS,
            FinancieroDifferenceKind::PAYMENT_WITHOUT_RECEIPT,
            FinancieroDifferenceKind::DOUBLE_RECEIPT,
            FinancieroDifferenceKind::DOUBLE_PAYMENT,
            FinancieroDifferenceKind::AGREEMENT_BRIDGE_NOT_ZERO,
        ];
    }

    public function differences(?string $from = null): iterable
    {
        $agreements = $this->paidAgreements($from);
        $ofAgreements = array_fill_keys(array_merge(...array_column($agreements, 'receipts')), true);
        $settled = [];

        foreach ($this->records->pages('receipts') as ['items' => $items, 'after' => $after, 'upTo' => $upTo]) {
            $receipts = array_column($items, null, 'receipt_number');
            $known = PaymentReceipt::query()
                ->with('payable')
                ->whereNull('reversed_at')
                ->where('financiero_receipt_number', '>', $after)
                ->when($upTo !== null, fn ($query) => $query->where('financiero_receipt_number', '<=', $upTo))
                ->get()
                ->keyBy('financiero_receipt_number');

            yield from $this->unknownToAms(array_diff_key($receipts, $known->all()), $from);
            yield from $this->withoutReceipt($known, $receipts, $from);

            foreach (array_intersect_key($receipts, $ofAgreements) as $number => $receipt) {
                if ($receipt['state'] === self::STANDING) {
                    $settled[$number] = MoneyFactory::fromDecimalString($receipt['amount']);
                }
            }
        }

        yield from $this->paidTwice($from);
        yield from $this->unsettledAgreements($agreements, $settled);
    }

    /**
     * @param  array<int, array<string, mixed>>  $receipts
     * @return iterable<FoundDifference>
     */
    private function unknownToAms(array $receipts, ?string $from): iterable
    {
        $receipts = array_filter($receipts, fn (array $receipt): bool => $receipt['state'] === self::STANDING
            && isset(InvoiceSeries::MODELS[$receipt['source_type']])
            && ! self::isBefore($from, $receipt['collected_on']));
        $invoices = $this->invoicesOf($receipts);

        foreach ($receipts as $number => $receipt) {
            $invoice = $invoices->get("{$receipt['source_type']}:{$receipt['source_id']}");

            // A receipt of no invoice of AMS is told by the invoice itself.
            if ($invoice === null) {
                continue;
            }

            // Its notice may be on its way: Financiero says the day, not the hour.
            if ($receipt['collected_on'] >= LocalDate::today()) {
                $this->left[] = [self::TYPE, (string) $number];

                continue;
            }

            if ($this->leaves(self::TYPE, (string) $number, $invoice->updated_at)) {
                continue;
            }

            $payments = $this->standingPayments($invoice);
            // An older release gave no number; and one paid before AMS kept its payments has none.
            $isKnown = $payments->contains(fn (Model $payment): bool => $payment instanceof PaymentReceipt && $payment->financiero_receipt_number === null)
                || ($payments->isEmpty() && $invoice->paid_at !== null);

            if ($isKnown) {
                continue;
            }

            yield new FoundDifference(
                match (true) {
                    $payments->isEmpty() => FinancieroDifferenceKind::RECEIPT_UNKNOWN_TO_AMS,
                    $payments->contains(fn (Model $payment): bool => $payment instanceof ElectronicPayment) => FinancieroDifferenceKind::DOUBLE_PAYMENT,
                    default => FinancieroDifferenceKind::DOUBLE_RECEIPT,
                },
                self::TYPE,
                (string) $number,
                ['invoice' => (int) $invoice->consecutive, 'payments' => $this->describe($payments)],
                $receipt,
            );
        }
    }

    /**
     * @param  Collection<int, PaymentReceipt>  $known
     * @param  array<int, array<string, mixed>>  $receipts
     * @return iterable<FoundDifference>
     */
    private function withoutReceipt(Collection $known, array $receipts, ?string $from): iterable
    {
        foreach ($known as $number => $payment) {
            $receipt = $receipts[$number] ?? null;

            if (($receipt !== null && $receipt['state'] === self::STANDING)
                || self::isBefore($from, $payment->created_at)
                || $this->leaves(self::TYPE, (string) $number, $payment->created_at)) {
                continue;
            }

            yield new FoundDifference(
                FinancieroDifferenceKind::PAYMENT_WITHOUT_RECEIPT,
                self::TYPE,
                (string) $number,
                ['invoice' => (int) $payment->payable?->getAttribute('consecutive'), 'payments' => $this->describe(collect([$payment]))],
                $receipt,
            );
        }
    }

    /**
     * The invoices with more than one payment standing in AMS.
     *
     * @return iterable<FoundDifference>
     */
    private function paidTwice(?string $from): iterable
    {
        $types = array_map(fn (string $model): string => (new $model)->getMorphClass(), array_values(InvoiceSeries::MODELS));
        $payments = DB::table('electronic_payments')->where('status', TransactionStatus::SUCCEEDED)->whereIn('payable_type', $types)->select('payable_type', 'payable_id')
            ->unionAll(DB::table('property_tax_payment_receipts')->whereNull('reversed_at')->select('payable_type', 'payable_id'));

        $paid = DB::query()->fromSub($payments, 'payments')->groupBy('payable_type', 'payable_id')->havingRaw('count(*) > 1')->select('payable_type', 'payable_id')->orderBy('payable_id')->get();

        foreach ($paid as $row) {
            $invoice = (new (Model::getActualClassNameForMorph($row->payable_type)))->newQuery()->find($row->payable_id);

            if ($invoice === null || self::isBefore($from, $invoice->created_at) || $this->leaves($row->payable_type, (string) $invoice->consecutive, $invoice->updated_at)) {
                continue;
            }

            $standing = $this->standingPayments($invoice);

            yield new FoundDifference(
                $standing->contains(fn (Model $payment): bool => $payment instanceof ElectronicPayment) ? FinancieroDifferenceKind::DOUBLE_PAYMENT : FinancieroDifferenceKind::DOUBLE_RECEIPT,
                $row->payable_type,
                (string) $invoice->consecutive,
                ['invoice' => (int) $invoice->consecutive, 'payments' => $this->describe($standing)],
                null,
            );
        }
    }

    /**
     * The agreements paid in full, with what was paid and the receipts that
     * settled their years. One with a payment AMS did not book is out.
     *
     * @return list<array{consecutive: int, paid: Money, receipts: list<int>}>
     */
    private function paidAgreements(?string $from): array
    {
        $agreements = [];

        foreach (Agreement::query()->whereNotNull('paid_at')->whereNull('annulled_at')->with(['payments' => fn ($query) => $query->whereNull('reversed_at')])->lazyById(500) as $agreement) {
            $vouchers = FinancieroPosting::query()
                ->where('postable_type', (new AgreementPayment)->getMorphClass())
                ->whereIn('postable_id', $agreement->payments->modelKeys())
                ->where('operation', FinancieroPostingOperation::VOUCHER)
                ->orderBy('booking_cycle')
                ->get()
                ->keyBy('postable_id');
            $isBooked = $agreement->payments->every(fn (AgreementPayment $payment): bool => $vouchers->get($payment->id)?->status === FinancieroPostingStatus::POSTED);

            if (! $isBooked || self::isBefore($from, $agreement->paid_at) || $this->leaves('agreement', (string) $agreement->consecutive, $agreement->updated_at)) {
                continue;
            }

            $agreements[] = [
                'consecutive' => (int) $agreement->consecutive,
                'paid' => $agreement->activePaidAmount(),
                'receipts' => $vouchers->flatMap(fn (FinancieroPosting $voucher): array => (array) ($voucher->financiero_reference['id_recibos'] ?? []))->map(intval(...))->values()->all(),
            ];
        }

        return $agreements;
    }

    /**
     * The paid agreements whose money was not all turned into the receipts of
     * their years: what is missing stays in the bridge account.
     *
     * @param  list<array{consecutive: int, paid: Money, receipts: list<int>}>  $agreements
     * @param  array<int, Money>  $settled  the receipts that stand, by number
     * @return iterable<FoundDifference>
     */
    private function unsettledAgreements(array $agreements, array $settled): iterable
    {
        foreach ($agreements as ['consecutive' => $consecutive, 'paid' => $paid, 'receipts' => $receipts]) {
            $total = array_reduce(array_intersect_key($settled, array_flip($receipts)), fn (Money $sum, Money $amount): Money => $sum->add($amount), MoneyFactory::zero());

            if (! $total->equals($paid)) {
                yield new FoundDifference(
                    FinancieroDifferenceKind::AGREEMENT_BRIDGE_NOT_ZERO,
                    'agreement',
                    (string) $consecutive,
                    ['paid' => MoneyFactory::toWholeUnitDecimalString($paid)],
                    ['settled' => MoneyFactory::toWholeUnitDecimalString($total), 'left' => MoneyFactory::toWholeUnitDecimalString($paid->subtract($total))],
                );
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $receipts
     * @return Collection<string, Invoice|AuthorizedInvoice> by type and number
     */
    private function invoicesOf(array $receipts): Collection
    {
        return collect(InvoiceSeries::MODELS)->flatMap(fn (string $model, string $type) => $model::query()
            ->whereIn('consecutive', array_column(array_filter($receipts, fn (array $receipt): bool => $receipt['source_type'] === $type), 'source_id'))
            ->get()
            ->mapWithKeys(fn (Model $invoice): array => ["{$type}:{$invoice->consecutive}" => $invoice]));
    }

    /**
     * @return Collection<int, PaymentReceipt|ElectronicPayment>
     */
    private function standingPayments(Invoice|AuthorizedInvoice $invoice): Collection
    {
        return PaymentReceipt::query()->whereMorphedTo('payable', $invoice)->whereNull('reversed_at')->get()
            ->toBase()
            ->concat(ElectronicPayment::query()->whereMorphedTo('payable', $invoice)->where('status', TransactionStatus::SUCCEEDED)->get());
    }

    /**
     * @param  Collection<int, PaymentReceipt|ElectronicPayment>  $payments
     * @return list<string> each by its type and number
     */
    private function describe(Collection $payments): array
    {
        return $payments
            ->map(fn (Model $payment): string => $payment->getMorphClass().' '.($payment instanceof PaymentReceipt ? $payment->consecutive : $payment->getKey()))
            ->sort()->values()->all();
    }
}
