<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\DocumentLedger;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Services\Treasury\PaymentReconciliationService;
use App\Office\Support\LocalDate;
use App\Traits\HasConsecutive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Money\Money;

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
 * @property Money $amount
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
     * Tried again when the database breaks a deadlock with it.
     *
     * @param  list<array{fiscal_year: int, concept: string, amount: int|float|string}>|null  $allocation  how Financiero split the money, when it said so; it must settle the document
     * @param  FinancieroPosting|null  $message  the message that told of it, which becomes the receipt's posting
     * @param  CarbonInterface|null  $collectedOn  the day the money was received; today when null
     */
    public static function record(
        Model $payable,
        Money|int|string $amount,
        ?string $ip = null,
        ?string $officeUserId = null,
        ?int $financieroReceiptNumber = null,
        ?array $allocation = null,
        ?FinancieroPosting $message = null,
        ?CarbonInterface $collectedOn = null,
    ): self {
        return DB::transaction(function () use ($payable, $amount, $ip, $officeUserId, $financieroReceiptNumber, $allocation, $message, $collectedOn) {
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
            $posting = app(FinancieroPostingRecorder::class)->external($receipt, ['financiero_receipt_number' => $financieroReceiptNumber], message: $message);

            if (DocumentLedger::supports($payable)) {
                app(LedgerOutbox::class)->record(LedgerEventKind::PAYMENT, $receipt, $collectedOn ?? LocalDate::at($receipt->created_at), $officeUserId, $posting, $allocation);
            }

            return $receipt;
        }, attempts: 3);
    }

    /**
     * @param  CarbonInterface|null  $reversedOn  the day it was undone; today when null
     * @return bool whether it was undone now; false when it already was
     */
    public function reverse(?CarbonInterface $reversedOn = null): bool
    {
        return DB::transaction(function () use ($reversedOn): bool {
            $reversedAt = static::query()->whereKey($this->getKey())->lockForUpdate()->value('reversed_at');

            if ($this->reversed_at !== null || $reversedAt !== null) {
                $this->reversed_at ??= $reversedAt;

                return false;
            }

            $this->reversed_at = now();
            $this->save();

            app(PaymentReconciliationService::class)->markUnpaid($this->payable);

            if (DocumentLedger::supports($this->payable)) {
                app(LedgerOutbox::class)->record(LedgerEventKind::PAYMENT_REVERSAL, $this, $reversedOn);
            }

            return true;
        });
    }
}
