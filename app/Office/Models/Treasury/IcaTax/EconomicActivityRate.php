<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $economic_activity_id
 * @property int $valid_from_year
 * @property int|null $valid_to_year
 * @property string $rate_per_mil
 */
class EconomicActivityRate extends Model
{
    use AuditsChanges;

    protected $table = 'ica_tax_economic_activity_rates';

    protected $fillable = ['economic_activity_id', 'valid_from_year', 'valid_to_year', 'rate_per_mil'];

    protected function casts(): array
    {
        return [
            'valid_from_year' => 'integer',
            'valid_to_year' => 'integer',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(EconomicActivity::class, 'economic_activity_id');
    }

    public function appliesTo(int $fiscalYear): bool
    {
        return $this->valid_from_year <= $fiscalYear && ($this->valid_to_year === null || $this->valid_to_year >= $fiscalYear);
    }
}
