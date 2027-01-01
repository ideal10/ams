<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Exceptions\Treasury\LaterAgreementPaymentException;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Services\Treasury\PaymentReconciliationService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use App\Traits\HasConsecutive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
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
 * @property string|null $office_user_id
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
            'paid_on' => 'date:Y-m-d',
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

    public function officeUser(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class);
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
     * @param  array<string, int|float|string>  $installmentAmounts  installment id => amount covered by this payment, in whole pesos
     * @param  array{payment_method?: string|null, bank_account?: string|null, paid_on?: string|null, concept?: string|null}  $details  how and when the money was collected
     * @param  bool  $syncToFinanciero  false for payments whose books already exist in Financiero
     * @param  FinancieroPosting|null  $message  the message that told of it, when Financiero did; it becomes the payment's posting
     */
    public static function record(
        Agreement $agreement,
        array $installmentAmounts,
        ?string $ip = null,
        ?string $officeUserId = null,
        array $details = [],
        bool $syncToFinanciero = true,
        ?FinancieroPosting $message = null,
    ): self {
        return DB::transaction(function () use ($agreement, $installmentAmounts, $ip, $officeUserId, $details, $syncToFinanciero, $message) {
            // Two abonos at once would both count the same years as covered. Read again once
            // locked, since its amounts per year may have been frozen while this one waited.
            Agreement::query()->whereKey($agreement->getKey())->lockForUpdate()->first();
            $agreement->refresh();

            $installmentAmounts = array_map(fn (int|float|string $amount): Money => MoneyFactory::fromDecimalString((string) $amount), $installmentAmounts);
            $amount = array_reduce($installmentAmounts, fn (Money $sum, Money $covered): Money => $sum->add($covered), MoneyFactory::zero());
            $settledBefore = $agreement->settledYears();
            $paidAfter = $agreement->activePaidAmount()->add(MoneyFactory::ceilToMajorUnit($amount));

            $payment = new self([
                'agreement_id' => $agreement->id,
                'consecutive' => static::nextConsecutive(),
                'amount' => $amount,
                'ip' => $ip,
                'office_user_id' => $officeUserId,
                'payment_method' => $details['payment_method'] ?? null,
                'bank_account' => $details['bank_account'] ?? null,
                'paid_on' => isset($details['paid_on']) ? Carbon::parse($details['paid_on'])->toDateString() : null,
                'concept' => $details['concept'] ?? null,
                'settled_years' => array_values(array_diff($agreement->coveredYears($paidAfter), $settledBefore)),
            ]);
            $payment->save();

            foreach ($installmentAmounts as $installmentId => $installmentAmount) {
                $payment->installments()->attach($installmentId, ['amount' => MoneyFactory::toDecimalString($installmentAmount)]);
            }

            $installments = $agreement->installments()->whereIn('id', array_keys($installmentAmounts))->get();

            foreach ($installments as $installment) {
                if ($installment->paidAmount()->greaterThanOrEqual($installment->amount)) {
                    $installment->forceFill(['paid_at' => $installment->paid_at ?? now()])->save();
                }
            }

            if ($agreement->installments()->whereNull('paid_at')->doesntExist()) {
                app(PaymentReconciliationService::class)->markPaid($agreement);
            }

            $postings = app(FinancieroPostingRecorder::class);
            $posting = $syncToFinanciero
                ? $postings->queue($payment, FinancieroPostingOperation::VOUCHER)
                : $postings->external($payment, ['source' => 'financiero'], message: $message);

            app(LedgerOutbox::class)->record(LedgerEventKind::PAYMENT, $payment, $payment->paid_on ?? LocalDate::at($payment->created_at), $officeUserId, $posting);

            return $payment;
        });
    }

    /**
     * Whether a later payment on the same agreement is still standing. Settled
     * years assume every earlier payment stands, so payments are reversed
     * newest first. Read under a lock, so one just recorded or undone counts.
     */
    private function hasLaterActivePayment(): bool
    {
        return static::query()
            ->where('agreement_id', $this->agreement_id)
            ->whereNull('reversed_at')
            ->where('consecutive', '>', $this->consecutive)
            ->lockForUpdate()
            ->first(['id']) !== null;
    }

    /**
     * @param  CarbonInterface|null  $reversedOn  the day it was undone; today when null
     * @return bool whether it was undone now; false when it already was
     *
     * @throws LaterAgreementPaymentException when it is not the newest one standing
     */
    public function reverse(?CarbonInterface $reversedOn = null): bool
    {
        return DB::transaction(function () use ($reversedOn): bool {
            $agreement = Agreement::query()->whereKey($this->agreement_id)->lockForUpdate()->firstOrFail();
            $reversedAt = static::query()->whereKey($this->getKey())->lockForUpdate()->value('reversed_at');

            if ($this->reversed_at !== null || $reversedAt !== null) {
                $this->reversed_at ??= $reversedAt;

                return false;
            }

            if ($this->hasLaterActivePayment()) {
                throw new LaterAgreementPaymentException;
            }

            $this->reversed_at = now();
            $this->save();

            // Read under a lock: another payment may have completed one since the caller's transaction began.
            foreach ($this->installments()->lockForUpdate()->get() as $installment) {
                $installment->forceFill(['paid_at' => null])->save();
            }

            if ($agreement->paid_at !== null) {
                app(PaymentReconciliationService::class)->markUnpaid($agreement);
            }

            // An abono from before the posting log is judged by its own sync columns.
            $posting = app(FinancieroPostingRecorder::class)->withdraw(
                $this,
                bookedBeforeLog: $this->financiero_synced_at !== null || $this->financiero_sync_error !== null,
            );

            app(LedgerOutbox::class)->record(LedgerEventKind::PAYMENT_REVERSAL, $this, $reversedOn, posting: $posting);

            return true;
        });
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
