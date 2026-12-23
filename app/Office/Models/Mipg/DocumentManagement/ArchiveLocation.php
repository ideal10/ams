<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\LocationKind;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place where paper is kept. The kind, the archive and the place that holds
 * it are set once: only the code, the name and whether it is in use change
 * later, so what is inside never ends up in another archive. Written only by
 * `ArchiveLocationWriter`; read as a tree through `ArchiveLocationTree`.
 *
 * @property string $id
 * @property int $number
 * @property string|null $parent_id
 * @property ArchiveStage $archive
 * @property LocationKind $kind
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class ArchiveLocation extends Model
{
    use AuditsChanges, HasFactory, HasUlids;

    protected $fillable = ['number', 'parent_id', 'archive', 'kind', 'code', 'name', 'is_active'];

    protected static function booted(): void
    {
        self::creating(fn (self $location) => $location->setAttribute('parent_key', $location->parent_id ?? ''));
    }

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'archive' => ArchiveStage::class,
            'kind' => LocationKind::class,
            'is_active' => 'boolean',
        ];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['parent_key'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    public function label(): string
    {
        return $this->kind->label().' '.$this->code;
    }
}
