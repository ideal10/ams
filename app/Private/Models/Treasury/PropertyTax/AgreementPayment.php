<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Models\PrivateUser;
use App\Private\Services\Treasury\PaymentReconciliationService;
use App\Private\Support\Money\MoneyFactory;
use App\Traits\HasConsecutive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * Property Tax Agreement Payment ("abono")
 *
 * One payment transaction against an `Agreement`, possibly covering several
 * installments at once. Marks each fully-covered installment paid, and marks
 * the agreement itself paid (via `PaymentReconciliationService`, reused
 * as-is — `Agreement` is just another payable `Model` for that service) once
 * every installment on it is paid.
 *
 * @property string $id
 * @property string $agreement_id
 * @property int $consecutive
 * @property Money $amount
 * @property string|null $ip
 * @property string|null $private_user_id
 * @property CarbonInterface|null $reversed_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AgreementPayment extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids;

    protected $table = 'property_tax_agreement_payments';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'reversed_at' => 'datetime',
        ];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    public function privateUser(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class);
    }

    public function installments(): BelongsToMany
    {
        return $this->belongsToMany(
            AgreementInstallment::class,
            'property_tax_agreement_payment_installments',
            'agreement_payment_id',
            'agreement_installment_id',
        )->withPivot('amount')->withTimestamps();
    }

    /**
     * @param  array<string, float>  $installmentAmounts  installment id => amount covered by this payment
     */
    public static function record(
        Agreement $agreement,
        array $installmentAmounts,
        ?string $ip = null,
        ?string $privateUserId = null,
    ): self {
        return DB::transaction(function () use ($agreement, $installmentAmounts, $ip, $privateUserId) {
            $amount = array_sum($installmentAmounts);

            $payment = new self([
                'agreement_id' => $agreement->id,
                'consecutive' => static::nextConsecutive(),
                'amount' => $amount,
                'ip' => $ip,
                'private_user_id' => $privateUserId,
            ]);
            $payment->save();

            foreach ($installmentAmounts as $installmentId => $installmentAmount) {
                $payment->installments()->attach($installmentId, ['amount' => $installmentAmount]);
            }

            $installments = $agreement->installments()->whereIn('id', array_keys($installmentAmounts))->get();

            foreach ($installments as $installment) {
                $covered = $installment->payments()
                    ->whereNull('property_tax_agreement_payments.reversed_at')
                    ->sum('property_tax_agreement_payment_installments.amount');

                if (bccomp((string) $covered, MoneyFactory::toDecimalString($installment->amount), 2) >= 0) {
                    $installment->forceFill(['paid_at' => $installment->paid_at ?? now()])->save();
                }
            }

            if ($agreement->installments()->whereNull('paid_at')->doesntExist()) {
                app(PaymentReconciliationService::class)->markPaid($agreement);
            }

            return $payment;
        });
    }

    public function reverse(): void
    {
        if ($this->reversed_at !== null) {
            return;
        }

        $this->reversed_at = now();
        $this->save();

        foreach ($this->installments as $installment) {
            $installment->forceFill(['paid_at' => null])->save();
        }

        $agreement = $this->agreement;

        if ($agreement->paid_at !== null) {
            app(PaymentReconciliationService::class)->markUnpaid($agreement);
        }
    }
}
