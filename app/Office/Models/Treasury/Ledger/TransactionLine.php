<?php

namespace App\Office\Models\Treasury\Ledger;

use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\Ledger\LedgerCategory;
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
 * record and the fiscal year they belong to; lines of a tax whose concepts
 * each municipality configures (ICA) also carry the concept's code, and the
 * period when it is filed several times a year.
 *
 * @property int $id
 * @property string $transaction_id
 * @property string|null $property_id
 * @property string|null $property_record_id
 * @property int|null $fiscal_year
 * @property int|null $period Filing period within the fiscal year; null for a yearly amount
 * @property LedgerCategory $category Always the concept's; set by `TreasuryLedger`
 * @property LedgerConcept $concept
 * @property string|null $concept_code The municipality's own code for the concept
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
            'category' => LedgerCategory::class,
            'concept' => LedgerConcept::class,
            'amount' => MoneyCast::class,
            'fiscal_year' => 'integer',
            'period' => 'integer',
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
