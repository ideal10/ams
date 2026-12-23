<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A risk of the unit and the control over it, with how well it is designed.
 *
 * @property string $id
 * @property string $internal_audit_id
 * @property int $number
 * @property string $description
 * @property int $probability
 * @property int $impact
 * @property string $control
 * @property array<string, string>|null $design
 * @property int $design_rating
 */
class AuditRisk extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'internal_audit_risks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'probability' => 'integer', 'impact' => 'integer', 'design' => 'array', 'design_rating' => 'integer'];
    }

    public function tests(): HasMany
    {
        return $this->hasMany(AuditTest::class, 'internal_audit_risk_id');
    }
}
