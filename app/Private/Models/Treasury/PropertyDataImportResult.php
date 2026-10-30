<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Private\Enums\Treasury\PropertyDataImportType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Property Data Import Result
 *
 * This model represents updates to property data from IGAC.
 *
 * @property int $id
 * @property string $type Type of data import (e.g., 'igac_r1', 'igac_res').
 * @property string $readable_type Readable type of the data import.
 * @property string $status pending|processing|completed|completed_with_errors|failed
 * @property string $filename Name of the file associated with the data import.
 * @property string $file Stored file associated with the data import.
 * @property string|null $exception Exception message if any error occurred during processing.
 * @property Collection $details Collection of details related to the data import.
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyDataImportResult extends Model
{
    use AuditsChanges;

    protected $fillable = ['type', 'file', 'filename', 'ip'];

    protected $appends = ['readable_type'];

    protected $hidden = ['file'];

    protected function casts(): array
    {
        return ['finished_at' => 'datetime'];
    }

    public function readableType(): Attribute
    {
        return new Attribute(
            get: fn () => PropertyDataImportType::tryFrom($this->type)?->label()
                ?? match ($this->type) {
                    'r1' => PropertyDataImportType::IGAC_R1->label(),
                    'r2' => PropertyDataImportType::IGAC_R2->label(),
                    'res' => PropertyDataImportType::IGAC_RES->label(),
                    default => $this->type,
                },
        );
    }

    /**
     * Which detail lines the import page shows when the user has not picked a
     * filter: everything while it runs, nothing once it finished cleanly, and
     * only the failed lines when it finished with errors or failed.
     */
    public function defaultDetailFilter(): string
    {
        return match ($this->status) {
            'completed' => 'none',
            'completed_with_errors', 'failed' => 'error',
            default => 'all',
        };
    }

    public function details(): HasMany
    {
        return $this->hasMany(PropertyDataImportResultDetail::class, 'import_result_id');
    }
}
