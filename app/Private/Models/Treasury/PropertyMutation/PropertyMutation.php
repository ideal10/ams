<?php

namespace App\Private\Models\Treasury\PropertyMutation;

use App\Models\Concerns\AuditsChanges;
use App\Private\Enums\Treasury\PropertyMutationIssueSeverity;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Models\PrivateUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Mutation (Cancela / Inscribe)
 *
 * A staff-entered batch of IGAC-style edits to property records and owners,
 * authorized by an uploaded proof document. See PropertyMutationApplier.
 *
 * @property string $id
 * @property int $consecutive
 * @property PropertyMutationStatus $status
 * @property string|null $document_path Storage path of the proof document
 * @property string|null $document_filename Original filename of the proof document
 * @property string|null $ip
 * @property string|null $created_by
 * @property string|null $applied_by
 * @property CarbonInterface|null $applied_at
 * @property string|null $annulled_by
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $validated_at When the issues were last computed
 * @property Collection<int, PropertyMutationLine> $lines
 * @property Collection<int, PropertyMutationIssue> $issues
 * @property PrivateUser|null $creator
 * @property PrivateUser|null $applier
 * @property PrivateUser|null $annuller
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyMutation extends Model
{
    use AuditsChanges, HasFactory, HasUlids, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => PropertyMutationStatus::class,
            'applied_at' => 'datetime',
            'annulled_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    /**
     * Discarded drafts are counted, so numbers are never reused. The row lock
     * only holds inside a transaction.
     */
    public static function nextConsecutive(): int
    {
        return ((int) static::withTrashed()->lockForUpdate()->max('consecutive')) + 1;
    }

    public function isDraft(): bool
    {
        return $this->status === PropertyMutationStatus::DRAFT;
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PropertyMutationLine::class, 'mutation_id')->orderBy('position');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(PropertyMutationIssue::class, 'mutation_id')->orderBy('id');
    }

    public function effects(): HasManyThrough
    {
        return $this->hasManyThrough(PropertyMutationEffect::class, PropertyMutationLine::class, 'mutation_id', 'line_id');
    }

    public function hasBlockingIssues(): bool
    {
        return $this->issues()->where('severity', PropertyMutationIssueSeverity::ERROR)->exists();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class, 'created_by');
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class, 'applied_by');
    }

    public function annuller(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class, 'annulled_by');
    }

    /**
     * Re-validation only refreshes the timestamp; the issues themselves are not audited.
     *
     * @return list<string>
     */
    protected function auditIgnoredOnlyChanges(): array
    {
        return ['validated_at', 'updated_at'];
    }
}
