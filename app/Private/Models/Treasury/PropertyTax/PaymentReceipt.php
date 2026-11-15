<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Models\PrivateUser;
use App\Private\Services\Treasury\PaymentReconciliationService;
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
 * @property string|null $private_user_id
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

    public function privateUser(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class);
    }

    public static function record(Model $payable, float $amount, ?string $ip = null, ?string $privateUserId = null, ?int $financieroReceiptNumber = null): self
    {
        return DB::transaction(function () use ($payable, $amount, $ip, $privateUserId, $financieroReceiptNumber) {
            $receipt = new self([
                'consecutive' => static::nextConsecutive(),
                'amount' => $amount,
                'financiero_receipt_number' => $financieroReceiptNumber,
                'ip' => $ip,
                'private_user_id' => $privateUserId,
            ]);

            $receipt->payable()->associate($payable);
            $receipt->save();

            app(PaymentReconciliationService::class)->markPaid($payable);

            return $receipt;
        });
    }

    public function reverse(): void
    {
        if ($this->reversed_at !== null) {
            return;
        }

        $this->reversed_at = now();
        $this->save();

        app(PaymentReconciliationService::class)->markUnpaid($this->payable);
    }
}
