<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Office\Casts\Treasury\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * One taxed activity of a declaration (legacy `tesoindustria_ciiu`), with
 * the code, name and rate copied as they were when it was calculated.
 *
 * @property int $id
 * @property string $declaration_id
 * @property int|null $economic_activity_id
 * @property string|null $establishment_id
 * @property string $activity_code
 * @property string $activity_name
 * @property string $rate_per_mil
 * @property Money $income
 * @property Money $tax
 */
class DeclarationActivity extends Model
{
    protected $table = 'ica_tax_declaration_activities';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'income' => MoneyCast::class,
            'tax' => MoneyCast::class,
        ];
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(EconomicActivity::class, 'economic_activity_id');
    }
}
