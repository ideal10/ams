<?php

namespace App\Office\Models\Mipg\QualityDocuments;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\DocumentManagement\StoredDocument;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A version of a quality document, with its file in the private disk.
 *
 * @property string $id
 * @property string $quality_document_id
 * @property int $number
 * @property string $version
 * @property CarbonInterface|null $approved_on
 * @property bool $is_change
 * @property string|null $changes
 * @property string $responsible_identification
 * @property string $responsible_name
 * @property string|null $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $sha256
 * @property string|null $legacy_file
 * @property CarbonInterface $created_at
 * @property-read QualityDocument $document
 * @property-read OfficeUser|null $creator
 */
class QualityDocumentVersion extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['version' => '', 'is_change' => false, 'responsible_identification' => '', 'responsible_name' => '', 'original_name' => '', 'mime_type' => '', 'size' => 0, 'sha256' => ''];

    protected function casts(): array
    {
        return ['number' => 'integer', 'approved_on' => 'date:Y-m-d', 'is_change' => 'boolean', 'size' => 'integer'];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['path', 'legacy_file', 'created_by'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(QualityDocument::class, 'quality_document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'created_by');
    }

    public function stored(): ?StoredDocument
    {
        return $this->path === null ? null : new StoredDocument($this->path, $this->original_name, $this->mime_type, $this->size, $this->sha256);
    }

    /**
     * The columns that keep a stored file.
     *
     * @return array<string, mixed>
     */
    public static function fileColumns(StoredDocument $file): array
    {
        return ['path' => $file->path, 'original_name' => $file->name, 'mime_type' => $file->mimeType, 'size' => $file->size, 'sha256' => $file->sha256, 'legacy_file' => null];
    }
}
