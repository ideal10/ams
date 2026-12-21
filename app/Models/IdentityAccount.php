<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\IdentityAccountFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A person's central sign-in for the OpenID Connect issuer. Its ULID is the
 * `sub` every product receives; memberships say for which entities it may
 * sign in (docs/plans/ideal10-oauth-sso.md).
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property CarbonInterface|null $email_verified_at
 * @property string|null $password Null until a password is set or copied from a linked Office user.
 * @property bool $is_active
 * @property CarbonInterface|null $last_login_at
 */
class IdentityAccount extends Authenticatable
{
    /** @use HasFactory<IdentityAccountFactory> */
    use CentralConnection, HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<IdentityMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(IdentityMembership::class);
    }

    /**
     * The active membership for an active entity, or null when the account
     * may not sign in for it.
     */
    public function membershipFor(Entity $entity): ?IdentityMembership
    {
        if (! $this->is_active || ! $entity->is_active) {
            return null;
        }

        return $this->memberships()
            ->where('entity_id', $entity->getKey())
            ->where('is_active', true)
            ->first();
    }
}
