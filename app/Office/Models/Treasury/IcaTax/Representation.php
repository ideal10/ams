<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Counter\Models\CounterUser;
use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\PortalRole;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Counter user who may file and pay for a taxpayer. It exists only once
 * proven: by an access code staff gave the taxpayer, or by staff approving
 * the user's registration request. Staff may revoke it.
 *
 * @property int $id
 * @property string $counter_user_id
 * @property string $taxpayer_id
 * @property PortalRole $role
 * @property string $verified_by_method `access_code` or `registration`
 * @property string|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface|null $revoked_at
 * @property string|null $revoked_by
 * @property CounterUser $counterUser
 * @property Taxpayer $taxpayer
 */
class Representation extends Model
{
    use AuditsChanges;

    protected $table = 'ica_tax_representations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'role' => PortalRole::class,
            'approved_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }

    public function counterUser(): BelongsTo
    {
        return $this->belongsTo(CounterUser::class);
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }
}
