<?php

namespace App\Office\Models\Mipg\QualityDocuments;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\QualityDocuments\QualityDocumentStatus;
use App\Office\Models\Mipg\Processes\QualityProcess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A document of a process. Written only by `QualityDocumentWriter` and
 * `QualityDocumentImporter`.
 *
 * @property string $id
 * @property string $code
 * @property int $sequence
 * @property string|null $quality_process_id null when its process no longer existed in Financiero
 * @property int|null $legacy_process
 * @property string $quality_document_type_id
 * @property string|null $quality_policy_id
 * @property string $alternate_code
 * @property string $title
 * @property QualityDocumentStatus $status
 * @property CarbonInterface|null $status_on
 * @property string $status_reason
 * @property-read QualityProcess|null $process
 * @property-read QualityDocumentType $type
 * @property-read QualityPolicy|null $policy
 * @property-read Collection<int, QualityDocumentVersion> $versions
 * @property-read QualityDocumentVersion|null $latestVersion
 */
class QualityDocument extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['alternate_code' => '', 'status' => 'current', 'status_reason' => ''];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'legacy_process' => 'integer', 'status' => QualityDocumentStatus::class, 'status_on' => 'date:Y-m-d'];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(QualityProcess::class, 'quality_process_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(QualityDocumentType::class, 'quality_document_type_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(QualityPolicy::class, 'quality_policy_id');
    }

    /** The latest first. */
    public function versions(): HasMany
    {
        return $this->hasMany(QualityDocumentVersion::class)->orderByDesc('number');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(QualityDocumentVersion::class)->ofMany('number', 'max');
    }
}
