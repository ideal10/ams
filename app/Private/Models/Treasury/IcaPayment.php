<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Money\Money;

/**
 * ICA (Industry and Commerce Tax) Payment
 *
 * The payable behind an electronic payment of one installment of an ICA
 * liquidation. AMS has no ICA domain: the liquidation lives in Financiero,
 * which is also where the cash receipt is booked. This row is only the
 * snapshot taken when the payment was notified, so `ElectronicPayment` has
 * something to settle and the voucher job has something to post.
 *
 * @property string $id
 * @property int $financiero_liquidation_id Financiero's `tesoindustria.id_industria`
 * @property string $taxpayer_identification
 * @property int $fiscal_year
 * @property int $installment The installment this payment settles (1-based)
 * @property int $installments How many installments the liquidation has
 * @property Money $amount
 * @property array<string, mixed>|null $snapshot The liquidation as Financiero reported it
 * @property CarbonInterface|null $paid_at
 * @property int|null $financiero_receipt_id Financiero's `tesoreciboscaja.id_recibos`, once posted
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class IcaPayment extends Model
{
    use AuditsChanges, HasFactory, HasUlids;

    protected $table = 'ica_payments';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'snapshot' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function electronicPayments(): MorphMany
    {
        return $this->morphMany(ElectronicPayment::class, 'payable');
    }

    /**
     * The snapshot is a copy of Financiero's liquidation, not something AMS
     * staff change, and it is large.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return ['snapshot'];
    }
}
