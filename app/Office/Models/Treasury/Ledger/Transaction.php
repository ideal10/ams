<?php

namespace App\Office\Models\Treasury\Ledger;

use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\OfficeUser;
use App\Traits\HasConsecutive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Money\Money;

/**
 * Treasury Transaction
 *
 * One business event on a taxpayer account (a charge, a payment, a settlement,
 * a reversal or an adjustment), broken down into lines. Append-only: written
 * only through `TreasuryLedger`, never updated. `idempotency_key` makes
 * recording the same event twice a no-op.
 *
 * @property string $id
 * @property int $consecutive
 * @property string $taxpayer_account_id
 * @property TransactionKind $kind
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string $idempotency_key
 * @property Money $amount Sum of the lines' absolute effect, as the event reported it
 * @property CarbonInterface $occurred_on
 * @property string|null $reverses_transaction_id
 * @property string|null $created_by
 * @property string|null $notes
 * @property TaxpayerAccount $account
 * @property Collection<int, TransactionLine> $lines
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Transaction extends Model
{
    use HasConsecutive, HasUlids;

    protected $table = 'treasury_transactions';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => TransactionKind::class,
            'amount' => MoneyCast::class,
            'occurred_on' => 'date:Y-m-d',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TaxpayerAccount::class, 'taxpayer_account_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransactionLine::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'created_by');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_transaction_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_transaction_id');
    }
}
