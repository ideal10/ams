<?php

namespace App\Models;

use Database\Factories\IdentityMembershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * An identity account may sign in for this entity. For an entity with a
 * tenant it names the tenant `office_users` row the person is, and keeps a
 * copy of that user's role names (refreshed by `identity:link-office-users`)
 * because the central issuer cannot read tenant databases per request.
 *
 * @property int $id
 * @property string $identity_account_id
 * @property string $entity_id
 * @property string|null $office_user_id
 * @property list<string>|null $roles
 * @property bool $is_active
 */
class IdentityMembership extends Model
{
    /** @use HasFactory<IdentityMembershipFactory> */
    use CentralConnection, HasFactory;

    protected $fillable = [
        'identity_account_id',
        'entity_id',
        'office_user_id',
        'roles',
        'is_active',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'roles' => 'array',
            'is_active' => 'boolean',
        ];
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
}
