<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A taxpayer's establishment in the municipality, with the activities it
 * carries out (dated, so the registry keeps its history).
 *
 * @property string $id
 * @property string $taxpayer_id
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $mercantile_registration
 * @property int|null $employees
 * @property string|null $assets
 * @property bool $has_signs Has signs or billboards (avisos y tableros)
 * @property bool $is_main
 * @property CarbonInterface|null $opened_on
 * @property CarbonInterface|null $closed_on
 * @property string|null $legacy_id
 */
class Establishment extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'ica_tax_establishments';

    protected $fillable = [
        'taxpayer_id', 'name', 'address', 'phone', 'email', 'mercantile_registration', 'employees', 'assets',
        'has_signs', 'is_main', 'opened_on', 'closed_on', 'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'employees' => 'integer',
            'has_signs' => 'boolean',
            'is_main' => 'boolean',
            'opened_on' => 'date',
            'closed_on' => 'date',
        ];
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(EstablishmentActivity::class);
    }

    public function isOpenOn(CarbonInterface $date): bool
    {
        return ($this->opened_on === null || $this->opened_on->lte($date)) && ($this->closed_on === null || $this->closed_on->gte($date));
    }
}
