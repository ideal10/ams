<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\IdentityAccessRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Someone who cannot prove which user of an entity's Financiero is theirs
 * asks Ideal 10 to approve it (Financiero → Acceso a Financiero in the Admin).
 *
 * @property int $id
 * @property string $identity_account_id
 * @property string $entity_id
 * @property string|null $message What the person wrote: nothing in it is proved.
 * @property int|null $proved_financiero_user_id The user whose password they typed right, which could not be linked.
 * @property string $status One of the constants below; a pending one past `expires_at` has expired.
 * @property CarbonInterface $expires_at
 * @property int|null $financiero_user_id The user approved.
 * @property string|null $reason Of a refusal; the person reads it.
 * @property int|null $decided_by
 * @property CarbonInterface|null $decided_at
 */
class IdentityAccessRequest extends Model
{
    /** @use HasFactory<IdentityAccessRequestFactory> */
    use CentralConnection, HasFactory;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    /** The person verified the entity by themselves meanwhile. */
    public const CLOSED = 'closed';

    public const DAYS_OPEN = 7;

    protected $fillable = [
        'identity_account_id',
        'entity_id',
        'message',
        'proved_financiero_user_id',
        'status',
        'expires_at',
        'financiero_user_id',
        'reason',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'proved_financiero_user_id' => 'integer',
            'financiero_user_id' => 'integer',
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', self::PENDING)->where('expires_at', '>', now());
    }

    public function isOpen(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<IdentityAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(IdentityAccount::class, 'identity_account_id');
    }

    /**
     * @return BelongsTo<Entity, $this>
     */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    /**
     * @return BelongsTo<AdminUser, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'decided_by');
    }
}
