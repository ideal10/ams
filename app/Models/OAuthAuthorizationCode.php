<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A one-time authorization code. The key is the SHA-256 of the code the
 * client received, so a leaked table cannot be replayed.
 *
 * @property string $id
 * @property string $oauth_client_id
 * @property string $identity_account_id
 * @property string $entity_id
 * @property string $redirect_uri
 * @property list<string> $scopes
 * @property string|null $nonce
 * @property string $code_challenge S256 PKCE challenge.
 * @property CarbonInterface $auth_time
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $consumed_at
 */
class OAuthAuthorizationCode extends Model
{
    use CentralConnection;

    protected $table = 'oauth_authorization_codes';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'oauth_client_id',
        'identity_account_id',
        'entity_id',
        'redirect_uri',
        'scopes',
        'nonce',
        'code_challenge',
        'auth_time',
        'expires_at',
        'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'auth_time' => 'datetime',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', $code);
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
