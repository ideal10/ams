<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Models\Parties\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * One row of a withholding or self-withholding return (legacy
 * `tesoindustriaretenciones_det`): who was withheld from and how much.
 * Imported rows have no base or rate, as Financiero never stored them.
 * Withholdings practiced on a taxpayer prefill line 27 of its annual
 * return.
 *
 * @property int $id
 * @property string $declaration_id
 * @property string|null $party_id
 * @property string $identification
 * @property string $name
 * @property Money|null $base
 * @property string|null $rate_per_mil
 * @property Money $amount
 * @property Declaration $declaration
 */
class WithholdingDetail extends Model
{
    protected $table = 'ica_tax_withholding_details';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'base' => MoneyCast::class,
            'amount' => MoneyCast::class,
        ];
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
