<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document of a file: a paper one, counted in folios, or an electronic one
 * with its stored copy and the hash that later proves it did not change. A
 * withdrawn one stays listed with its reason.
 *
 * @property string $id
 * @property string $archive_file_id
 * @property int $position
 * @property string $type
 * @property string $name
 * @property CarbonInterface $date
 * @property ArchiveSupport $support
 * @property int $folios
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $sha256
 * @property string $registered_by
 * @property string $withdrawn_reason
 * @property-read OfficeUser $registrar
 */
class ArchiveDocument extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'date' => 'date:Y-m-d', 'support' => ArchiveSupport::class, 'folios' => 'integer', 'size' => 'integer'];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ArchiveFile::class, 'archive_file_id');
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'registered_by');
    }

    public function isWithdrawn(): bool
    {
        return $this->withdrawn_reason !== '';
    }
}
