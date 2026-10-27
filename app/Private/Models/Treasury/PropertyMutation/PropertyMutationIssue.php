<?php

namespace App\Private\Models\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationIssueSeverity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Mutation Issue
 *
 * An error or warning from a property mutation's last validation; frozen, with
 * the warnings acknowledged, once the mutation is applied.
 *
 * @property int $id
 * @property string $mutation_id
 * @property string|null $line_id Null for issues about the whole mutation
 * @property PropertyMutationIssueSeverity $severity
 * @property string $code Translation key under exceptions.private.treasury.property_mutation.issues
 * @property string $message
 * @property CarbonInterface|null $acknowledged_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyMutationIssue extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'severity' => PropertyMutationIssueSeverity::class,
            'acknowledged_at' => 'datetime',
        ];
    }

    public function mutation(): BelongsTo
    {
        return $this->belongsTo(PropertyMutation::class, 'mutation_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(PropertyMutationLine::class, 'line_id');
    }
}
