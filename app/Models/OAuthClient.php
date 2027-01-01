<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\OAuthClientFactory;
use Illuminate\Database\Eloquent\Builder;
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
 * @property string|null $service_secret The same secret, encrypted, to call that product's own API (App\Services\Identity\FinancieroUserApi).
 * @property list<string> $redirect_uris
 * @property list<string>|null $post_logout_redirect_uris
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface|null $users_imported_at First complete import of the Financiero's users; it opens registration.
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
        'service_secret',
        'redirect_uris',
        'post_logout_redirect_uris',
        'revoked_at',
        'users_imported_at',
    ];

    protected $hidden = [
        'secret',
        'service_secret',
    ];

    protected function casts(): array
    {
        return [
            'secret' => 'hashed',
            'service_secret' => 'encrypted',
            'redirect_uris' => 'array',
            'post_logout_redirect_uris' => 'array',
            'revoked_at' => 'datetime',
            'users_imported_at' => 'datetime',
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
     * Financiero clients that can sign people in: not revoked, of an active entity.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUsableFinanciero(Builder $query): void
    {
        $query->where('product', self::PRODUCT_FINANCIERO)
            ->whereNull('revoked_at')
            ->whereHas('entity', fn (Builder $entity) => $entity->where('is_active', true));
    }

    /**
     * Those whose people can register: AMS can ask that Financiero about its
     * users, and has copied them once.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpenForRegistration(Builder $query): void
    {
        $query->usableFinanciero()->whereNotNull('service_secret')->whereNotNull('users_imported_at');
    }

    /**
     * An address of the entity's Financiero, from where it asked to return
     * after signing in, so an installation in a folder or with its own name
     * works too. Null when that is not a Financiero's.
     */
    public function financieroUrl(string $path): ?string
    {
        $callback = (string) ($this->redirect_uris[0] ?? '');

        return $this->product === self::PRODUCT_FINANCIERO && str_ends_with($callback, '/identity/callback')
            ? Str::beforeLast($callback, '/identity/callback').$path
            : null;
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
