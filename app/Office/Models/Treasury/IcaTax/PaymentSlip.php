<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * A numbered payment slip (recibo oficial de pago) for a filed declaration,
 * or one of its installments: what is owed with interest worked out to the
 * slip's expiry and the discount that holds until then. Its numbers start
 * above every imported Financiero liquidation (`id_industria`), as old
 * barcodes and slips share one service code.
 *
 * @property string $id
 * @property int|null $number null for a Financiero cash receipt imported by `dfu:ica-tax`
 * @property int|null $legacy_receipt_id Financiero's `tesoreciboscaja.id_recibos`, for an imported receipt
 * @property string $declaration_id
 * @property int|null $installment
 * @property PaymentSlipStatus $status
 * @property Money $capital
 * @property Money $interest
 * @property Money $discount
 * @property Money $total
 * @property list<array{concept: string, concept_code: string|null, amount: string}> $breakdown
 * @property CarbonInterface $issued_on
 * @property CarbonInterface $expires_on
 * @property CarbonInterface|null $paid_at
 * @property string|null $payment_reference
 * @property CarbonInterface|null $voided_at
 * @property string|null $created_by
 * @property Declaration $declaration
 */
class PaymentSlip extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'ica_tax_payment_slips';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'installment' => 'integer',
            'status' => PaymentSlipStatus::class,
            'capital' => MoneyCast::class,
            'interest' => MoneyCast::class,
            'discount' => MoneyCast::class,
            'total' => MoneyCast::class,
            'breakdown' => 'array',
            'issued_on' => 'date',
            'expires_on' => 'date',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class);
    }
}
