<?php

namespace App\Office\Models\Treasury\Ledger;

use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyRecord;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * Treasury Transaction Line
 *
 * One signed amount of a transaction: positive increases what the taxpayer
 * owes, negative reduces it. Property tax lines name the property, the
 * record and the fiscal year they belong to.
 *
 * @property int $id
 * @property string $transaction_id
 * @property string|null $property_id
 * @property string|null $property_record_id
 * @property int|null $fiscal_year
 * @property LedgerConcept $concept
 * @property Money $amount
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class TransactionLine extends Model
{
    protected $table = 'treasury_transaction_lines';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'concept' => LedgerConcept::class,
            'amount' => MoneyCast::class,
            'fiscal_year' => 'integer',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class, 'property_record_id');
    }
}
