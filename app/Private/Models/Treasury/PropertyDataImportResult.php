<?php

namespace App\Private\Models\Treasury;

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
 * @property string $status Indicates if the import is currently being processed.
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
    protected $fillable = ['type', 'file'];

    protected $appends = ['readable_type'];

    protected $hidden = ['file'];

    protected function casts(): array
    {
        return ['finished_at' => 'datetime'];
    }

    public function readableType(): Attribute
    {
        return new Attribute(
            get: fn () => match ($this->type) {
                'igac_r1' => 'IGAC Anual R1',
                'igac_res' => 'IGAC Resolución',
                default => throw new \InvalidArgumentException("Unknown data import type: {$this->type}"),
            }
        );
    }

    public function details(): HasMany
    {
        return $this->hasMany(PropertyDataImportResultDetail::class, 'import_result_id');
    }
}
