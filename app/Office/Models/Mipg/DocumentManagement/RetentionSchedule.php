<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\DocumentManagement\RetentionScheduleStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A version of the entity's retention table. Only a draft changes its series:
 * files hang from the series of an approved version, so a new table is a copy
 * of it that later takes its place. Written only by `RetentionScheduleWriter`.
 *
 * @property string $id
 * @property int $number
 * @property string $name
 * @property string|null $approval_act
 * @property CarbonInterface|null $approval_date
 * @property string|null $validation_act
 * @property CarbonInterface|null $validation_date
 * @property string|null $registry_number
 * @property CarbonInterface|null $registry_date
 * @property string|null $notes
 * @property RetentionScheduleStatus $status
 * @property CarbonInterface|null $effective_from
 * @property CarbonInterface|null $effective_until
 * @property int $revision
 * @property-read Collection<int, RetentionSeries> $series
 */
class RetentionSchedule extends Model
{
    use AuditsChanges, HasFactory, HasUlids;

    /** What its form edits, besides the series. */
    public const array HEADER = [
        'name', 'approval_act', 'approval_date', 'validation_act', 'validation_date', 'registry_number', 'registry_date', 'notes',
    ];

    protected $fillable = ['number', ...self::HEADER, 'status', 'effective_from', 'effective_until', 'revision'];

    protected $attributes = ['status' => 'draft', 'revision' => 1];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'approval_date' => 'date:Y-m-d',
            'validation_date' => 'date:Y-m-d',
            'registry_date' => 'date:Y-m-d',
            'status' => RetentionScheduleStatus::class,
            'effective_from' => 'date:Y-m-d',
            'effective_until' => 'date:Y-m-d',
            'revision' => 'integer',
        ];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['revision'];
    }

    /** Its number is what people call it by. */
    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function series(): HasMany
    {
        return $this->hasMany(RetentionSeries::class)
            ->orderBy('office_code')->orderBy('dependency_code')->orderBy('series_code')->orderBy('subseries_code');
    }

    public function isDraft(): bool
    {
        return $this->status === RetentionScheduleStatus::Draft;
    }

    /**
     * The version in force on a day, which is the one applied to the files
     * closed that day.
     *
     * @param  string  $day  Y-m-d
     */
    #[Scope]
    protected function inForceOn(Builder $query, string $day): void
    {
        $query->where('status', '!=', RetentionScheduleStatus::Draft)->where('effective_from', '<=', $day)
            ->where(fn (Builder $query) => $query->whereNull('effective_until')->orWhere('effective_until', '>=', $day))
            ->orderByDesc('effective_from');
    }
}
