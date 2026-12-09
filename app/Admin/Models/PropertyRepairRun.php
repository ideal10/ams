<?php

namespace App\Admin\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One correction applied to a tenant's property tables by a dev admin. Lives
 * in the tenant database, so it only works while tenancy is initialized.
 *
 * @property string $id
 * @property int $admin_id
 * @property string $admin_name
 * @property string $action_key
 * @property string $reason
 * @property array<string, mixed>|null $summary
 * @property string $status 'applied' or 'reverted'
 * @property CarbonInterface|null $reverted_at
 * @property string|null $reverted_by_name
 * @property string|null $revert_reason
 */
class PropertyRepairRun extends Model
{
    use HasUlids;

    public const STATUS_APPLIED = 'applied';

    public const STATUS_REVERTED = 'reverted';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'reverted_at' => 'datetime',
        ];
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(PropertyRepairSnapshot::class, 'run_id')->orderBy('sequence');
    }
}
