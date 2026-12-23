<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\Mipg\InternalAudit\Concerns\HasDocuments;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What was reported of an action on a day, with its evidence.
 *
 * @property string $id
 * @property string $improvement_action_id
 * @property CarbonInterface $date
 * @property int $percent
 * @property string $description
 * @property CarbonInterface $created_at
 * @property-read ImprovementAction $action
 * @property-read OfficeUser $author
 */
class ActionProgress extends Model
{
    use AuditsChanges, HasDocuments, HasUlids;

    protected $table = 'improvement_action_progress';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'percent' => 'integer'];
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(ImprovementAction::class, 'improvement_action_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'created_by');
    }
}
