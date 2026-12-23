<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A kind of document the files of a series hold.
 *
 * @property string $id
 * @property string $retention_series_id
 * @property int $position
 * @property string $name
 */
class RetentionDocumentType extends Model
{
    use HasUlids;

    protected $fillable = ['position', 'name'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(RetentionSeries::class, 'retention_series_id');
    }
}
