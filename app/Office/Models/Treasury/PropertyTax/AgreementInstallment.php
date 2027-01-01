<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Money\Money;

/**
 * Property Tax Agreement Installment ("cuota")
 *
 * One scheduled payment on an `Agreement`. financiero supplies the schedule
 * (due date + amount per installment) at agreement-creation time — there is
 * no domain rule here for how many installments an agreement should have.
 *
 * @property string $id
 * @property string $agreement_id
 * @property int $number
 * @property CarbonInterface $due_date
 * @property Money $amount
 * @property CarbonInterface|null $paid_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AgreementInstallment extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'property_tax_agreement_installments';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'paid_at' => 'datetime',
            'amount' => MoneyCast::class,
        ];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(
            AgreementPayment::class,
            'property_tax_agreement_payment_installments',
            'agreement_installment_id',
            'agreement_payment_id',
        )->withPivot('amount')->withTimestamps();
    }

    /**
     * What its standing payments cover of it.
     */
    public function paidAmount(): Money
    {
        return MoneyFactory::fromDecimalString((string) $this->payments()
            ->whereNull('property_tax_agreement_payments.reversed_at')
            ->sum('property_tax_agreement_payment_installments.amount'));
    }
}
