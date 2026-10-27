<?php

namespace App\Private\Models\Treasury\PropertyMutation;

use App\Contracts\HasPiiFields;
use App\Enums\IdType;
use App\Enums\PiiMaskType;
use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Mutation Line Owner
 *
 * An owner a property mutation line inscribes for its fiscal year.
 *
 * @property string $id
 * @property string $line_id
 * @property int $order
 * @property string $name
 * @property IdType $identification_type
 * @property string $identification_number
 * @property bool $is_main
 * @property PropertyMutationLine $line
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyMutationLineOwner extends Model implements HasPiiFields
{
    use AuditsChanges, HasFactory, HasUlids;

    protected $guarded = ['id'];

    public function piiFields(): array
    {
        return [
            'name' => PiiMaskType::PARTIAL_START,
            'identification_number' => PiiMaskType::PARTIAL_END,
        ];
    }

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'identification_type' => IdType::class,
            'is_main' => 'boolean',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(PropertyMutationLine::class, 'line_id');
    }
}
