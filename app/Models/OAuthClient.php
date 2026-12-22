<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\OAuthClientFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A relying party of the OpenID Connect issuer: one product of one entity
 * (for example the entity's Financiero). Its ULID is the `client_id`; the
 * secret is stored hashed. Every client is first-party, so no consent screen
 * is shown.
 *
 * @property string $id
 * @property string $entity_id
 * @property string $product
 * @property string $name
 * @property string $secret
 * @property list<string> $redirect_uris
 * @property list<string>|null $post_logout_redirect_uris
 * @property CarbonInterface|null $revoked_at
 */
class OAuthClient extends Model
{
    /** @use HasFactory<OAuthClientFactory> */
    use CentralConnection, HasFactory, HasUlids;

    public const PRODUCT_FINANCIERO = 'financiero';

    /** The entity's Office (AMS staff portal) signing in through the issuer it runs next to. */
    public const PRODUCT_OFFICE = 'office';

    protected $table = 'oauth_clients';

    protected $fillable = [
        'entity_id',
        'product',
        'name',
        'secret',
        'redirect_uris',
        'post_logout_redirect_uris',
        'revoked_at',
    ];

    protected $hidden = [
        'secret',
    ];

    protected function casts(): array
    {
        return [
            'secret' => 'hashed',
            'redirect_uris' => 'array',
            'post_logout_redirect_uris' => 'array',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Entity, $this>
     */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    /**
     * The product's name as people know it: "AMS" for Office, "Financiero".
     */
    public function productLabel(): string
    {
        return match ($this->product) {
            self::PRODUCT_OFFICE => 'AMS',
            self::PRODUCT_FINANCIERO => 'Financiero',
            default => Str::headline($this->product),
        };
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->entity !== null && $this->entity->is_active;
    }

    /**
     * Redirect URIs are compared exactly, as OpenID Connect requires.
     */
    public function allowsRedirectUri(string $uri): bool
    {
        return in_array($uri, $this->redirect_uris ?? [], true);
    }

    public function allowsPostLogoutRedirectUri(string $uri): bool
    {
        return in_array($uri, $this->post_logout_redirect_uris ?? [], true);
    }

    public function secretMatches(string $secret): bool
    {
        return $secret !== '' && Hash::check($secret, $this->secret);
    }
}
