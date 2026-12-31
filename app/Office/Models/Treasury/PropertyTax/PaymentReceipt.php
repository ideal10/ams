<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Models\OfficeUser;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\DocumentLedger;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Services\Treasury\PaymentReconciliationService;
use App\Traits\HasConsecutive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

/**
 * Property Tax Payment Receipt
 *
 * Represents an in-person cash-desk receipt ("recibo de caja") authorized by
 * treasury staff. Settles an `Invoice` or `AuthorizedInvoice` (any `Payable`),
 * the same way an `ElectronicPayment` does for online payment channels.
 *
 * @property string $id
 * @property int $consecutive
 * @property string $payable_id
 * @property string $payable_type
 * @property float $amount
 * @property int|null $financiero_receipt_number The Financiero cash receipt (`tesoreciboscaja.id_recibos`) it was recorded from
 * @property string|null $ip
 * @property string|null $office_user_id
 * @property CarbonInterface|null $reversed_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PaymentReceipt extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids;

    protected $table = 'property_tax_payment_receipts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'reversed_at' => 'datetime',
        ];
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function officeUser(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class);
    }

    /**
     * Tried again when the worker that sends the payable's copy to Financiero
     * writes on that copy's posting meanwhile, as right after it is issued.
     *
     * @param  list<array{fiscal_year: int, concept: string, amount: int|float|string}>|null  $allocation  how Financiero split the money, when it said so; it must settle the document
     */
    public static function record(Model $payable, float $amount, ?string $ip = null, ?string $officeUserId = null, ?int $financieroReceiptNumber = null, ?array $allocation = null): self
    {
        return DB::transaction(function () use ($payable, $amount, $ip, $officeUserId, $financieroReceiptNumber, $allocation) {
            $receipt = new self([
                'consecutive' => static::nextConsecutive(),
                'amount' => $amount,
                'financiero_receipt_number' => $financieroReceiptNumber,
                'ip' => $ip,
                'office_user_id' => $officeUserId,
            ]);

            $receipt->payable()->associate($payable);
            $receipt->save();

            app(PaymentReconciliationService::class)->markPaid($payable);

            // Financiero booked the cash receipt before telling AMS: the ledger records it, nothing is sent back.
            $posting = app(FinancieroPostingRecorder::class)->external($receipt, ['financiero_receipt_number' => $financieroReceiptNumber]);

            if (DocumentLedger::supports($payable)) {
                app(LedgerOutbox::class)->record(LedgerEventKind::PAYMENT, $receipt, $receipt->created_at, $officeUserId, $posting, $allocation);
            }

            return $receipt;
        }, attempts: 3);
    }

    public function reverse(): void
    {
        DB::transaction(function (): void {
            $reversedAt = static::query()->whereKey($this->getKey())->lockForUpdate()->value('reversed_at');

            if ($this->reversed_at !== null || $reversedAt !== null) {
                $this->reversed_at ??= $reversedAt;

                return;
            }

            $this->reversed_at = now();
            $this->save();

            app(PaymentReconciliationService::class)->markUnpaid($this->payable);

            if (DocumentLedger::supports($this->payable)) {
                app(LedgerOutbox::class)->record(LedgerEventKind::PAYMENT_REVERSAL, $this);
            }
        });
    }
}
