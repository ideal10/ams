<?php

namespace App\Private\Models\Treasury\ICATax;

use App\Models\Concerns\AuditsChanges;
use App\Traits\HasActiveState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * ICA Tax Economic Activity (CIIU)
 *
 * @property int $id
 * @property bool $is_active
 * @property string $code
 * @property string $name
 * @property float $rate
 * @property string|null $division_code
 * @property string|null $group_code
 * @property string|null $section_code
 * @property int $version
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class EconomicActivity extends Model
{
    use AuditsChanges, HasActiveState, HasFactory;

    protected $table = 'ica_tax_economic_activities';

    protected $fillable = [
        'is_active',
        'code',
        'name',
        'rate',
        'division_code',
        'group_code',
        'section_code',
        'version',
    ];
}
