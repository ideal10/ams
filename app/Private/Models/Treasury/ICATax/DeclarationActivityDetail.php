<?php

namespace App\Private\Models\Treasury\ICATax;

use App\Private\Casts\Treasury\MoneyCast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * ICA Tax Declaration Activity Detail
 *
 * Mirrors legacy `tesoindustria_ciiu` (the "Actividades Gravadas" tab): one
 * row per declared CIIU economic activity, with its declared income, the
 * rate applied, and the resulting tax value (income x rate / 1000).
 *
 * @property string $id
 * @property Money $income Declared income for this activity
 * @property float $rate The per-mille rate applied, snapshotted from EconomicActivity at declaration time
 * @property Money $value income x rate / 1000, rounded per the legacy formula
 * @property EconomicActivity|null $economicActivity
 * @property int|null $economic_activity_id
 * @property Declaration $declaration
 * @property string $declaration_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class DeclarationActivityDetail extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'ica_tax_declaration_activity_details';

    protected $fillable = [
        'income',
        'rate',
        'value',
        'economic_activity_id',
        'declaration_id',
    ];

    protected function casts(): array
    {
        return [
            'income' => MoneyCast::class,
            'value' => MoneyCast::class,
        ];
    }

    public function economicActivity(): BelongsTo
    {
        return $this->belongsTo(EconomicActivity::class, 'economic_activity_id');
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class, 'declaration_id');
    }
}
