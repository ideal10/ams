<?php

namespace App\Private\Models\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationEffectAction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Property Mutation Effect
 *
 * One row an applied property mutation line touched. Annulling replays these in
 * reverse order.
 *
 * @property int $id
 * @property string $line_id
 * @property PropertyMutationEffectAction $action
 * @property string $subject_type
 * @property string $subject_id
 * @property string|null $from_record_id For a re-pointed assessment, the record it pointed to before
 * @property PropertyMutationLine $line
 * @property Model|null $subject
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyMutationEffect extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'action' => PropertyMutationEffectAction::class,
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(PropertyMutationLine::class, 'line_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }
}
