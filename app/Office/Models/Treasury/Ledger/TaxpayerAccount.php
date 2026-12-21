<?php

namespace App\Office\Models\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Models\Parties\Party;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Money\Money;

/**
 * Taxpayer Account
 *
 * What one taxpayer owes or has in favor for one tax, kept as the sum of the
 * lines of its treasury transactions: positive is owed (saldo en contra),
 * negative is in favor (saldo a favor).
 *
 * @property string $id
 * @property string $taxpayer_identification
 * @property TaxType $tax_type
 * @property string|null $taxpayer_name
 * @property string|null $party_id The party the taxpayer is (`parties`), when linked.
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class TaxpayerAccount extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'taxpayer_accounts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tax_type' => TaxType::class,
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function lines(): HasManyThrough
    {
        return $this->hasManyThrough(TransactionLine::class, Transaction::class);
    }

    public function balance(): Money
    {
        return MoneyFactory::fromDecimalString((string) ($this->lines()->sum('treasury_transaction_lines.amount') ?: '0'));
    }
}
