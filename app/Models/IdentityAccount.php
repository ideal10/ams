<?php

namespace App\Models;

use App\Notifications\IdentityResetPassword;
use Carbon\CarbonInterface;
use Database\Factories\IdentityAccountFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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
 * @property string|null $password Null until a password is set (by mail, the `identity_accounts` broker) or copied from a linked Office user.
 * @property string|null $document_number The person's ID number (App\Services\Identity\DocumentNumber), asked once.
 * @property CarbonInterface|null $password_changed_at When a password was saved from a mailed link; null for one copied from Office.
 * @property bool $is_active
 * @property bool $is_support The one account Ideal 10 support shares; it enters every Financiero (`identity:support`).
 * @property CarbonInterface|null $last_login_at
 */
class IdentityAccount extends Authenticatable
{
    /** @use HasFactory<IdentityAccountFactory> */
    use CentralConnection, HasFactory, HasUlids, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'document_number',
        'password',
        'password_changed_at',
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
        'is_support' => false,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_support' => 'boolean',
        ];
    }

    public function hasPassword(): bool
    {
        return filled($this->getAuthPassword());
    }

    /**
     * Longer for the account several people share, which opens every entity.
     */
    public function minimumPasswordLength(): int
    {
        return $this->is_support ? 16 : 8;
    }

    /**
     * "¿Olvidó su contraseña?" on the issuer: the branded mail with a link to
     * create or change the central password.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new IdentityResetPassword($token));
    }

    /**
     * @return HasMany<IdentityMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(IdentityMembership::class);
    }

    /**
     * Its user in each entity's Financiero.
     *
     * @return HasMany<IdentityFinancieroUser, $this>
     */
    public function financieroUsers(): HasMany
    {
        return $this->hasMany(IdentityFinancieroUser::class);
    }

    /**
     * The account's own user in the Financiero of an entity.
     */
    public function financieroUserIn(Entity $entity): ?IdentityFinancieroUser
    {
        return $this->financieroUsers()->whereBelongsTo($entity)->first();
    }

    /**
     * Whether the account may sign in to a product of an entity: a Financiero
     * takes whoever is one of its users, and Ideal 10 support; any other
     * product, the entity's members.
     */
    public function mayEnter(OAuthClient $client): bool
    {
        if (! $this->is_active || ! $client->isUsable()) {
            return false;
        }

        return $client->product === OAuthClient::PRODUCT_FINANCIERO
            ? $this->is_support || $this->financieroUserIn($client->entity) !== null
            : $this->membershipFor($client->entity) !== null;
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
