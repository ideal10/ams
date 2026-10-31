<?php

namespace App\Private\Models\Treasury\ICATax;

use App\Models\Concerns\AuditsChanges;
use App\Traits\HasActiveState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * ICA Tax Sanction
 *
 * @property int $id
 * @property bool $is_active
 * @property string $name
 * @property float $rate
 * @property string|null $legacy_sanction_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Sanction extends Model
{
    use AuditsChanges, HasActiveState, HasFactory;

    protected $table = 'ica_tax_sanctions';

    protected $fillable = [
        'is_active',
        'name',
        'rate',
        'legacy_sanction_id',
    ];
}
