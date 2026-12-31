<?php

namespace App\Office\Models\Treasury;

use App\Events\ElectronicPaymentStatusUpdated;
use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\IcaTax\EcollectIcaSlipLookup;
use App\Office\Services\Treasury\Ledger\DocumentLedger;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Services\Treasury\PaymentReconciliationService;
use App\Office\Support\LocalDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * Electronic Payment
 *
 * This model represents an electronic payment transaction
 * It is used to store information about electronic payments, including
 *
 * @property string $id
 * @property TransactionStatus $status Transaction status
 * @property string|null $provider The gateway that processed this payment (e.g. 'ecollect', 'wompi')
 * @property string|null $redirect_url URL the gateway redirects the citizen to after payment
 * @property string|null $payment_url Gateway-provided URL where the citizen completes payment (service info)
 * @property string|null $service_transaction_id Internal transaction ID assigned by the payment service (service info)
 * @property string|null $cus Government-regulated transaction identifier (CUS), provided by some services (service info)
 * @property Money $amount The amount of the payment (service info)
 * @property string|null $currency The requested currency of the payment
 * @property string|null $service_currency The currency of the payment (service info)
 * @property string|null $service_currency_rate The exchange rate used for the payment, if applicable (service info)
 * @property string|null $payable_id The ID of the payable model; null for a rejected eCollect ERP Agent notification or a document AMS does not model
 * @property string|null $payable_type The type of the payable model
 * @property string|null $external_reference The document a payment with no payable settles, e.g. `financiero-agreement:42:installment:3`
 * @property mixed|null $service_data Additional data returned by the payment service, stored as JSON (service info)
 * @property CarbonInterface|null $processed_at The date and time when the payment was processed (service info)
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $created_at
 */
class ElectronicPayment extends Model
{
    use AuditsChanges, HasFactory, HasUlids;

    protected $table = 'electronic_payments';

    protected $guarded = [
        'payment_url',
        'service_transaction_id',
        'cus',
        'service_currency',
        'service_currency_rate',
        'service_data',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TransactionStatus::class,
            'amount' => MoneyCast::class,
            'service_data' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public static function fromPayable(mixed $payable, array $attributes = [])
    {
        return (new static(['amount' => $payable->amount, 'status' => TransactionStatus::CREATED, ...$attributes]))
            ->payable()
            ->associate($payable);
    }

    public function isOpenTransaction(): bool
    {
        return $this->status->isOpen();
    }

    /**
     * Transition status and, on a terminal outcome, reconcile the payable's
     * paid state through the shared reconciliation service (the same one
     * `PaymentReceipt` uses for cash-desk payments).
     *
     * The stored status is read under a row lock so two simultaneous
     * notifications for the same payment cannot both see it as not yet
     * succeeded and settle the payable twice. The Financiero voucher is queued
     * and only dispatched once the transaction commits, and so is the ledger
     * written, so neither can undo the payment.
     */
    public function updateStatus(TransactionStatus $status): void
    {
        DB::transaction(function () use ($status) {
            $storedStatus = $this->exists
                ? static::query()->whereKey($this->getKey())->lockForUpdate()->first(['id', 'status'])?->status
                : null;
            $wasSucceeded = ($storedStatus ?? $this->status) === TransactionStatus::SUCCEEDED;

            $this->status = $status;
            $this->processed_at = $status->isTerminal() ? ($this->processed_at ?? now()) : $this->processed_at;
            $this->save();

            $payable = $this->settledPayable();
            $service = app(PaymentReconciliationService::class);
            $postings = app(FinancieroPostingRecorder::class);
            $ledger = app(LedgerOutbox::class);

            if ($status === TransactionStatus::SUCCEEDED && ! $wasSucceeded) {
                $service->markPaid($payable);

                $posting = FinancieroElectronicPaymentVoucher::supports($payable)
                    ? $postings->queue($this, FinancieroPostingOperation::VOUCHER)
                    : null;

                if (DocumentLedger::supports($payable)) {
                    $ledger->record(LedgerEventKind::PAYMENT, $this, LocalDate::at($this->processed_at), posting: $posting);
                }
            } elseif ($wasSucceeded && $status !== TransactionStatus::SUCCEEDED) {
                $service->markUnpaid($payable);

                // Queued in order behind the voucher, or not needed when the voucher had not gone out.
                $posting = $postings->withdraw($this, bookedBeforeLog: FinancieroElectronicPaymentVoucher::supports($payable));

                if (DocumentLedger::supports($payable)) {
                    $ledger->record(LedgerEventKind::PAYMENT_REVERSAL, $this, posting: $posting);
                }
            }
        });

        ElectronicPaymentStatusUpdated::dispatch($this);
    }

    public function setRedirectUrl(string $url): void
    {
        $this->redirect_url = $url;
        $this->save();
    }

    public function setServiceTransactionId(string $service_transaction_id): void
    {
        $this->service_transaction_id = $service_transaction_id;
        $this->save();
    }

    public function updateWithServiceData(
        string $action,
        mixed $data,
        TransactionStatus $status,
        ?string $payment_url = null,
        ?string $service_transaction_id = null,
        ?string $cus = null,
        ?string $service_currency = null,
        ?string $service_currency_rate = null
    ): void {
        $this->status = $status;
        $this->payment_url = $payment_url;
        $this->service_transaction_id = $service_transaction_id;
        $this->cus = $cus;
        $this->service_currency = $service_currency;
        $this->service_currency_rate = $service_currency_rate;
        $this->insertServiceData($action, $data);
    }

    public function insertServiceData(string $action, mixed $data)
    {
        $service_data = $this->service_data;
        $service_data[] = [
            'action' => $action,
            'timestamp' => now()->toISOString(),
            'data' => $data,
        ];
        $this->service_data = $service_data;
    }

    /**
     * The last thing recorded under an action.
     *
     * @return array<string, mixed>
     */
    public function serviceDataFor(string $action): array
    {
        return collect($this->service_data)->where('action', $action)->last()['data'] ?? [];
    }

    /**
     * By the payment's own identifiers, or by what staff know of the document
     * it pays: invoice number, property, owner, taxpayer or liquidation.
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereKey($term)
            ->orWhere('service_transaction_id', 'like', "%{$term}%")
            ->orWhere('cus', 'like', "%{$term}%")
            ->orWhere('external_reference', 'like', "%{$term}%")
            ->orWhereHasMorph('payable', [Invoice::class, AuthorizedInvoice::class], fn (Builder $invoice) => $invoice->search($term))
            ->orWhereHasMorph('payable', [IcaPayment::class], fn (Builder $payment) => $payment
                ->where('taxpayer_identification', 'like', "%{$term}%")
                ->orWhere('financiero_liquidation_id', $term))
            ->orWhereIn('external_reference', PaymentSlip::query()
                ->whereHas('declaration', fn (Builder $declaration) => $declaration->where('taxpayer_identification', 'like', "%{$term}%"))
                ->selectRaw('CONCAT(?, number)', [EcollectIcaSlipLookup::EXTERNAL_REFERENCE_PREFIX])));
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The document it settles, even if removed (soft-deleted) since: the money
     * was received, so it must still be booked, or reversed.
     */
    public function settledPayable(): ?Model
    {
        if ($this->payable !== null || $this->payable_type === null || $this->payable_id === null) {
            return $this->payable;
        }

        return (new (self::getActualClassNameForMorph($this->payable_type)))->newQueryWithoutScopes()->find($this->payable_id);
    }

    protected function auditExcludedAttributes(): array
    {
        return ['redirect_url', 'payment_url'];
    }
}
