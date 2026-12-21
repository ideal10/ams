<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $establishment_id
 * @property int $economic_activity_id
 * @property bool $is_primary
 * @property CarbonInterface $valid_from
 * @property CarbonInterface|null $valid_to
 * @property EconomicActivity $activity
 */
class EstablishmentActivity extends Model
{
    use AuditsChanges;

    protected $table = 'ica_tax_establishment_activities';

    protected $fillable = ['establishment_id', 'economic_activity_id', 'is_primary', 'valid_from', 'valid_to'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(EconomicActivity::class, 'economic_activity_id');
    }
}
