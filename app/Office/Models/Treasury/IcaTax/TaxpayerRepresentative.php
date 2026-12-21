<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\RepresentativeRole;
use App\Office\Models\Parties\Party;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who represents a taxpayer, for a dated period.
 *
 * @property int $id
 * @property string $taxpayer_id
 * @property string $party_id
 * @property RepresentativeRole $role
 * @property CarbonInterface $valid_from
 * @property CarbonInterface|null $valid_to
 */
class TaxpayerRepresentative extends Model
{
    use AuditsChanges;

    protected $table = 'ica_tax_taxpayer_representatives';

    protected $fillable = ['taxpayer_id', 'party_id', 'role', 'valid_from', 'valid_to'];

    protected function casts(): array
    {
        return [
            'role' => RepresentativeRole::class,
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
