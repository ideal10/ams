<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasYearAmounts;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Support\Money\MoneyFactory;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * Property Tax Agreement ("acuerdo de pago")
 *
 * Spreads one property's multi-year tax debt across installments instead of
 * a single lump payment. Reuses already-computed `Assessment` totals the
 * same way `AuthorizedInvoice` does (via the shared `document`/
 * `property_tax_assessments_documents` pivot) — it does not recompute any
 * interest/discount math itself.
 *
 * @property string $id
 * @property string|null $property_id
 * @property string|null $account_statement_id
 * @property int $consecutive
 * @property float $total_amount
 * @property array<int> $years
 * @property CarbonInterface $agreed_at
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $paid_at
 * @property string|null $ip
 * @property Collection $assessments
 * @property Collection<AgreementInstallment> $installments
 * @property int|null $installments_count
 * @property int|null $paid_installments_count
 * @property string|null $paid_amount
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Agreement extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids, HasYearAmounts, SearchesByProperty, SoftDeletes;

    protected $table = 'property_tax_agreements';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'agreed_at' => 'datetime',
            'annulled_at' => 'datetime',
            'paid_at' => 'datetime',
            'total_amount' => MoneyCast::class,
        ];
    }

    public function auditedAttributes(): array
    {
        return ['annulled_at', 'paid_at'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function accountStatement(): BelongsTo
    {
        return $this->belongsTo(AccountStatement::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(AgreementInstallment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AgreementPayment::class);
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }

    /**
     * Adds `installments_count`, `paid_installments_count` and `paid_amount`
     * (sum of the non-reversed abonos, in whole pesos) for listings.
     *
     * @param  Builder<Agreement>  $query
     */
    public function scopeWithPaymentProgress(Builder $query): void
    {
        $query
            ->withCount([
                'installments',
                'installments as paid_installments_count' => fn (Builder $installments) => $installments->whereNotNull('paid_at'),
            ])
            ->withSum(['payments as paid_amount' => fn (Builder $payments) => $payments->whereNull('reversed_at')], self::wholePayments());
    }

    /**
     * @param  Builder<Agreement>  $query
     * @param  string|null  $status  One of `active`, `paid` or `annulled`; anything else applies no filter.
     */
    public function scopeWithStatus(Builder $query, ?string $status): void
    {
        match ($status) {
            'annulled' => $query->whereNotNull('annulled_at'),
            'paid' => $query->whereNull('annulled_at')->whereNotNull('paid_at'),
            'active' => $query->whereNull('annulled_at')->whereNull('paid_at'),
            default => null,
        };
    }

    /**
     * Sum of the agreement's payments that have not been reversed, in whole
     * pesos.
     */
    public function activePaidAmount(): Money
    {
        return MoneyFactory::fromDecimalString((string) ($this->payments()->whereNull('reversed_at')->sum(self::wholePayments()) ?: '0'));
    }

    /**
     * What each payment was booked for. Older ones may have cents, which the
     * voucher always rounded up.
     */
    private static function wholePayments(): Expression
    {
        return DB::raw('CEILING('.(new AgreementPayment)->qualifyColumn('amount').')');
    }

    /**
     * Fiscal years fully covered by `$paid`, paying the oldest year first,
     * which is the order the legacy abono flow settled them in.
     *
     * @return array<int, int>
     */
    public function coveredYears(Money $paid): array
    {
        $years = [];

        foreach ($this->printedYearAmounts() as $year) {
            $total = YearAmounts::total([$year]);

            if ($paid->lessThan($total)) {
                break;
            }

            $paid = $paid->subtract($total);
            $years[] = (int) $year['fiscal_year'];
        }

        return $years;
    }

    /**
     * Fiscal years the standing payments settled.
     *
     * @param  AgreementPayment|null  $upTo  the last payment to count; all of them when null
     * @return array<int, int>
     */
    public function settledYears(?AgreementPayment $upTo = null): array
    {
        $payments = $this->payments()
            ->whereNull('reversed_at')
            ->when($upTo, fn (Builder $payments) => $payments->where('consecutive', '<=', $upTo->consecutive))
            ->get(['id', 'amount', 'settled_years']);

        // One from before each payment said what it settled.
        if ($payments->contains(fn (AgreementPayment $payment): bool => $payment->settled_years === null)) {
            return $this->coveredYears($payments->reduce(
                fn (Money $paid, AgreementPayment $payment): Money => $paid->add(MoneyFactory::ceilToMajorUnit($payment->amount)),
                MoneyFactory::zero(),
            ));
        }

        return $payments->pluck('settled_years')->flatten()->map(fn (int|string $year): int => (int) $year)->unique()->values()->all();
    }

    public function annul(): void
    {
        if ($this->annulled_at !== null) {
            return;
        }

        DB::transaction(function (): void {
            static::query()->whereKey($this->getKey())->lockForUpdate()->first();

            // Newest first: a payment's settled years assume every earlier payment still stands.
            $this->payments()
                ->whereNull('reversed_at')
                ->orderByDesc('consecutive')
                ->get()
                ->each(fn (AgreementPayment $payment) => $payment->reverse());

            $this->annulled_at = now();
            $this->save();

            app(LedgerOutbox::class)->record(LedgerEventKind::CHARGE_REVERSAL, $this);
        });
    }
}
