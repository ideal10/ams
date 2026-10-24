<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Jobs\Treasury\PostAgreementPaymentVoucher;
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
 * @property string|null $payment_method
 * @property string|null $bank_account
 * @property CarbonInterface|null $paid_on
 * @property string|null $concept
 * @property array<int>|null $settled_years
 * @property array<int>|null $financiero_receipt_ids
 * @property CarbonInterface|null $financiero_synced_at
 * @property string|null $financiero_sync_error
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
            'paid_on' => 'date',
            'settled_years' => 'array',
            'financiero_receipt_ids' => 'array',
            'financiero_synced_at' => 'datetime',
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
     * @param  array{payment_method?: string|null, bank_account?: string|null, paid_on?: string|null, concept?: string|null}  $details  how and when the money was collected
     * @param  bool  $syncToFinanciero  false for historical payments whose books already exist in Financiero
     */
    public static function record(
        Agreement $agreement,
        array $installmentAmounts,
        ?string $ip = null,
        ?string $privateUserId = null,
        array $details = [],
        bool $syncToFinanciero = true,
    ): self {
        return DB::transaction(function () use ($agreement, $installmentAmounts, $ip, $privateUserId, $details, $syncToFinanciero) {
            $amount = array_sum($installmentAmounts);

            $paidBefore = $agreement->activePaidAmount();
            $paidAfter = $paidBefore->add(MoneyFactory::fromDecimalString((string) $amount));

            $payment = new self([
                'agreement_id' => $agreement->id,
                'consecutive' => static::nextConsecutive(),
                'amount' => $amount,
                'ip' => $ip,
                'private_user_id' => $privateUserId,
                'payment_method' => $details['payment_method'] ?? null,
                'bank_account' => $details['bank_account'] ?? null,
                'paid_on' => $details['paid_on'] ?? null,
                'concept' => $details['concept'] ?? null,
                'settled_years' => array_values(array_diff($agreement->coveredYears($paidAfter), $agreement->coveredYears($paidBefore))),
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

            if ($syncToFinanciero) {
                PostAgreementPaymentVoucher::dispatch($payment)->afterCommit();
            }

            return $payment;
        });
    }

    /**
     * Whether a later payment on the same agreement is still standing. Settled
     * years assume every earlier payment stands, so payments are reversed
     * newest first.
     */
    public function hasLaterActivePayment(): bool
    {
        return static::query()
            ->where('agreement_id', $this->agreement_id)
            ->whereNull('reversed_at')
            ->where('consecutive', '>', $this->consecutive)
            ->exists();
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

        // Payments never sent to Financiero (historical backfill, or reversed before the post ran) have nothing to undo there.
        if ($this->financiero_synced_at !== null || $this->financiero_sync_error !== null) {
            PostAgreementPaymentVoucher::dispatch($this, reversal: true)->afterCommit();
        }
    }

    /**
     * The financiero accounting of a payment is bookkeeping, not business data:
     * its sync outcome must not flood the audit trail.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return ['financiero_receipt_ids', 'financiero_synced_at', 'financiero_sync_error'];
    }
}
