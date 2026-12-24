<?php

namespace App\Office\Models\Mipg\QualityDocuments;

use App\Models\Concerns\AuditsChanges;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of policy, for the documents of the type Política.
 *
 * @property string $id
 * @property int $number
 * @property string $name
 * @property bool $is_active
 */
class QualityPolicy extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }
}
