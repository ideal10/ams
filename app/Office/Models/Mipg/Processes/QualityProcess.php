<?php

namespace App\Office\Models\Mipg\Processes;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\Processes\ProcessClassification;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A process of the entity. Written only by `ProcessWriter`, which also keeps
 * the copy of Financiero.
 *
 * @property string $id
 * @property int $number the id of its copy in Financiero
 * @property string $name
 * @property ProcessClassification $classification
 * @property string $prefix
 * @property bool $is_active
 * @property int|null $dependency_code
 * @property string $dependency_name
 * @property string $owner_identification
 * @property string $owner_name
 */
class QualityProcess extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['dependency_name' => '', 'owner_identification' => '', 'owner_name' => ''];

    protected function casts(): array
    {
        return ['number' => 'integer', 'classification' => ProcessClassification::class, 'is_active' => 'boolean', 'dependency_code' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }
}
