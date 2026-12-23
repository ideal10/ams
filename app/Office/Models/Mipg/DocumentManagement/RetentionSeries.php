<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Enums\Mipg\DocumentManagement\FinalDisposition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A series, or one of its subseries, of a dependency in a retention table:
 * the years it is kept in each archive and its final disposition. The
 * retention belongs to the series, never to a document type (Acuerdo AGN 001
 * de 2024, art. 5.1.1.1).
 *
 * @property string $id
 * @property string $retention_schedule_id
 * @property int $dependency_code
 * @property string $dependency_name
 * @property string $office_code
 * @property string $series_code
 * @property string $series_name
 * @property string $subseries_code
 * @property string $subseries_name
 * @property ArchiveSupport $support
 * @property int $management_years
 * @property int $central_years
 * @property FinalDisposition $disposition
 * @property string|null $procedure
 * @property-read RetentionSchedule $schedule
 * @property-read Collection<int, RetentionDocumentType> $documentTypes
 */
class RetentionSeries extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'retention_series';

    protected $fillable = [
        'dependency_code', 'dependency_name', 'office_code', 'series_code', 'series_name', 'subseries_code', 'subseries_name',
        'support', 'management_years', 'central_years', 'disposition', 'procedure',
    ];

    protected function casts(): array
    {
        return [
            'dependency_code' => 'integer',
            'support' => ArchiveSupport::class,
            'management_years' => 'integer',
            'central_years' => 'integer',
            'disposition' => FinalDisposition::class,
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(RetentionSchedule::class, 'retention_schedule_id');
    }

    public function documentTypes(): HasMany
    {
        return $this->hasMany(RetentionDocumentType::class)->orderBy('position');
    }

    /** "100-05.02", as folders are labelled. */
    public function fullCode(): string
    {
        return self::joinCode($this->office_code, $this->series_code, $this->subseries_code);
    }

    public function fullName(): string
    {
        return $this->subseries_name === '' ? $this->series_name : "{$this->series_name} / {$this->subseries_name}";
    }

    public static function joinCode(string $office, string $series, string $subseries): string
    {
        return $office.'-'.$series.($subseries === '' ? '' : '.'.$subseries);
    }

    /**
     * The row the form edits and the template carries.
     *
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            ...$this->only([
                'dependency_code', 'dependency_name', 'office_code', 'series_code', 'series_name', 'subseries_code', 'subseries_name',
                'management_years', 'central_years',
            ]),
            'code' => $this->fullCode(),
            'document_types' => $this->documentTypes->pluck('name')->all(),
            'support' => $this->support->value,
            'disposition' => $this->disposition->value,
            'procedure' => $this->procedure ?? '',
        ];
    }
}
