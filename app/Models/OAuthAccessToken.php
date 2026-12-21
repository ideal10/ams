<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * An opaque bearer token for the userinfo endpoint. The key is the SHA-256
 * of the token the client received.
 *
 * @property string $id
 * @property string $oauth_client_id
 * @property string $identity_account_id
 * @property string $entity_id
 * @property string|null $authorization_code_id
 * @property list<string> $scopes
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $revoked_at
 */
class OAuthAccessToken extends Model
{
    use CentralConnection;

    protected $table = 'oauth_access_tokens';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'oauth_client_id',
        'identity_account_id',
        'entity_id',
        'authorization_code_id',
        'scopes',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<OAuthClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(OAuthClient::class, 'oauth_client_id');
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
