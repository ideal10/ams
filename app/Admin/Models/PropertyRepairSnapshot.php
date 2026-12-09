<?php

namespace App\Admin\Models;

use App\Admin\Services\PropertyHealth\RowCodec;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The before and after state of one row a repair run touched. `before` is
 * null for a created row and `after` is null for a deleted one.
 *
 * @property int $id
 * @property string $run_id
 * @property int $sequence
 * @property string $table_name
 * @property string $row_id
 * @property string $operation 'created', 'updated' or 'deleted'
 * @property string|null $before RowCodec-encoded JSON
 * @property string|null $after RowCodec-encoded JSON
 */
class PropertyRepairSnapshot extends Model
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const DELETED = 'deleted';

    public $timestamps = false;

    protected $guarded = [];

    public function run(): BelongsTo
    {
        return $this->belongsTo(PropertyRepairRun::class, 'run_id');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function beforeRow(): ?array
    {
        return $this->before === null ? null : RowCodec::decode($this->before);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function afterRow(): ?array
    {
        return $this->after === null ? null : RowCodec::decode($this->after);
    }
}
