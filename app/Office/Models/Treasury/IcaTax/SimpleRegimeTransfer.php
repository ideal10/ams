<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * ICA that DIAN collected from a SIMPLE regime taxpayer and transferred to
 * the municipality, as DIAN reports it: the consolidated ICA with its avisos
 * and bomberil parts. Staff record it from DIAN's transfer information; the
 * taxpayer files no ICA return with AMS for it.
 *
 * @property int $id
 * @property string|null $taxpayer_id
 * @property string $identification
 * @property string|null $name
 * @property int $fiscal_year
 * @property int|null $period
 * @property Money $ica_amount
 * @property Money $signs_amount
 * @property Money $fire_department_amount
 * @property Money $total
 * @property CarbonInterface $transferred_on
 * @property string $dian_reference
 * @property string|null $created_by
 * @property Taxpayer|null $taxpayer
 */
class SimpleRegimeTransfer extends Model
{
    use AuditsChanges;

    protected $table = 'ica_tax_simple_regime_transfers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'period' => 'integer',
            'ica_amount' => MoneyCast::class,
            'signs_amount' => MoneyCast::class,
            'fire_department_amount' => MoneyCast::class,
            'total' => MoneyCast::class,
            'transferred_on' => 'date',
        ];
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }
}
