<?php

namespace App\Models;

use App\Enums\Portal;
use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Client;
use App\Site\Models\EntityLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\CentralConnection;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * An organization served by the IDEAL.10 ecosystem: a township or one of its
 * dependencies. It may run AMS (through its tenant) or exist only for the
 * directory and other products.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string|null $parent_id
 * @property int|null $entity_level_id
 * @property string $name Display name used in directories, Admin lists and search.
 * @property string $slug
 * @property string|null $subdomain DNS label shared by its Financiero host and, with a tenant, its AMS host.
 * @property string|null $code
 * @property bool $is_active
 * @property bool $is_listed Shown in the public Site directory (`/entidades`) while active.
 * @property bool $is_office_enabled
 * @property bool $is_counter_enabled
 * @property array{logo?: string|null, primary_color?: string|null, secondary_color?: string|null}|null $branding
 * @property int|null $client_id Site client whose logo is shown when `branding.logo` is empty.
 * @property-read string|null $logo_url
 * @property-read string $initials
 */
class Entity extends Model
{
    use AuditsChanges, CentralConnection, HasFactory, HasUlids;

    /** A lowercase DNS label: letters, digits and inner hyphens, at most 63 characters. */
    public const SUBDOMAIN_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    protected $fillable = [
        'tenant_id',
        'parent_id',
        'entity_level_id',
        'name',
        'slug',
        'subdomain',
        'code',
        'is_active',
        'is_listed',
        'is_office_enabled',
        'is_counter_enabled',
        'branding',
        'client_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_listed' => 'boolean',
            'is_office_enabled' => 'boolean',
            'is_counter_enabled' => 'boolean',
            'branding' => 'array',
        ];
    }

    /**
     * The entity a console command names by its id, slug or subdomain.
     */
    public static function findByKey(string $key): ?self
    {
        return self::query()->whereKey($key)->orWhere('slug', $key)->orWhere('subdomain', $key)->first();
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<EntityLevel, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(EntityLevel::class, 'entity_level_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Other systems the entity uses (website, ...). Financiero and AMS links are
     * built from the subdomain instead.
     *
     * @return HasMany<EntityLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(EntityLink::class)->orderBy('order');
    }

    /**
     * Public URL of the entity's logo: `branding.logo` (an absolute URL, or a
     * path on the "public" disk) or else its Site client's logo.
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $logo = $this->branding['logo'] ?? null;

            if (blank($logo)) {
                return $this->client?->img_url;
            }

            return preg_match('#^(https?:)?//|^/#', $logo) ? $logo : Storage::disk('public')->url($logo);
        });
    }

    /**
     * Up to two uppercase initials, shown when the entity has no logo.
     */
    protected function initials(): Attribute
    {
        return Attribute::get(function (): string {
            $words = collect(preg_split('/\s+/u', trim($this->name)))
                ->reject(fn (string $word): bool => $word === '' || in_array(mb_strtolower($word), ['de', 'del', 'la', 'el', 'los', 'las', 'y'], true))
                ->values();

            return mb_strtoupper(mb_substr($words->get(0, ''), 0, 1).mb_substr($words->get(1, ''), 0, 1)) ?: '?';
        });
    }

    /**
     * The entity's Financiero deployment: `{FINANCIERO_APP_SCHEME}://{subdomain}.{FINANCIERO_APP_HOST}`,
     * with `FINANCIERO_APP_PORT` only when it is not the scheme's default. Null
     * without a subdomain or a configured Financiero host.
     */
    public function financieroUrl(): ?string
    {
        $config = config('services.financiero', []);
        $host = $config['host'] ?? null;

        if (blank($this->subdomain) || blank($host)) {
            return null;
        }

        $scheme = filled($config['scheme'] ?? null) ? $config['scheme'] : 'https';

        return "{$scheme}://{$this->subdomain}.{$host}".self::portSuffix($scheme, $config['port'] ?? null);
    }

    /**
     * Office, the staff portal (`/office` on the entity's AMS host). Null when
     * the portal is not served (no tenant, inactive entity or portal disabled).
     */
    public function officeUrl(): ?string
    {
        $base = $this->isPortalEnabled(Portal::Office) ? $this->amsUrl() : null;

        return $base === null ? null : $base.'/office';
    }

    /**
     * Counter, the citizens' portal (the root of the entity's AMS host). Null
     * when the portal is not served.
     */
    public function counterUrl(): ?string
    {
        return $this->isPortalEnabled(Portal::Counter) ? $this->amsUrl() : null;
    }

    /**
     * Root URL of the entity's AMS host: its subdomain on the AMS base domain
     * (or, without a subdomain, its tenant's first domain), with the scheme and
     * port of APP_URL. Null without a tenant.
     */
    private function amsUrl(): ?string
    {
        if ($this->tenant_id === null) {
            return null;
        }

        $domain = $this->subdomain === null ? Domain::query()->where('tenant_id', $this->tenant_id)->orderBy('id')->value('domain') : null;

        if ($domain !== null && str_contains($domain, '.')) {
            $host = Str::lower($domain);
        } else {
            $label = $this->subdomain ?? $domain;
            $baseDomain = self::amsBaseDomain();

            if (blank($label) || blank($baseDomain)) {
                return null;
            }

            $host = "{$label}.{$baseDomain}";
        }

        $appUrl = parse_url((string) config('app.url'));
        $scheme = $appUrl['scheme'] ?? 'https';

        return "{$scheme}://{$host}".self::portSuffix($scheme, $appUrl['port'] ?? null);
    }

    private static function portSuffix(string $scheme, mixed $port): string
    {
        $defaultPort = ['http' => 80, 'https' => 443][$scheme] ?? null;

        if (blank($port) || (int) $port === $defaultPort) {
            return '';
        }

        return ':'.(int) $port;
    }

    /**
     * The subdomain a tenant domain stands for: its first label, when that is a
     * valid DNS label. Tenant domains are stored as bare labels ("cubarral") or
     * as full hosts ("cubarral.webams.co").
     */
    public static function subdomainFromDomain(?string $domain): ?string
    {
        $label = Str::lower(Str::before((string) $domain, '.'));

        return preg_match(self::SUBDOMAIN_PATTERN, $label) ? $label : null;
    }

    /**
     * The domain AMS subdomains hang from: the first domain that resolves
     * tenants by subdomain (`webams.co` in production).
     */
    public static function amsBaseDomain(): ?string
    {
        return collect(config('tenancy.subdomain_tenancy_domains') ?? config('tenancy.central_domains', []))->first();
    }

    /**
     * Subdomains of the tenant's domains; an entity with that tenant must use one.
     *
     * @return list<string>
     */
    public static function tenantSubdomains(string $tenantId): array
    {
        return Domain::query()->where('tenant_id', $tenantId)->orderBy('id')->pluck('domain')
            ->map(fn (string $domain): ?string => self::subdomainFromDomain($domain))
            ->filter()->unique()->values()->all();
    }

    /**
     * Keep the subdomain one of the tenant's after its domains changed: it
     * stays when still valid, else it becomes the tenant's first subdomain no
     * other entity uses, or none.
     */
    public function syncSubdomainWithTenant(): void
    {
        if ($this->tenant_id === null) {
            return;
        }

        $tenantSubdomains = self::tenantSubdomains($this->tenant_id);

        if ($this->subdomain !== null && in_array($this->subdomain, $tenantSubdomains, true)) {
            return;
        }

        $taken = self::query()->whereKeyNot($this->getKey())->whereIn('subdomain', $tenantSubdomains)->pluck('subdomain')->all();

        $this->update(['subdomain' => collect($tenantSubdomains)->first(fn (string $subdomain): bool => ! in_array($subdomain, $taken, true))]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Entities the public Site directory lists: active and marked as listed.
     *
     * @param  Builder<self>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->active()->where('is_listed', true);
    }

    /**
     * Parent first, root last.
     *
     * @return Collection<int, self>
     */
    public function ancestors(): Collection
    {
        $ancestors = new Collection;
        $visited = [$this->getKey() => true];
        $current = $this->parent;

        while ($current !== null && ! isset($visited[$current->getKey()])) {
            $ancestors->push($current);
            $visited[$current->getKey()] = true;
            $current = $current->parent;
        }

        return $ancestors;
    }

    /**
     * Every entity below this one, breadth first.
     *
     * @return Collection<int, self>
     */
    public function descendants(): Collection
    {
        $descendants = new Collection;
        $visited = [$this->getKey() => true];
        $frontier = [$this->getKey()];

        while ($frontier !== []) {
            $children = self::query()->whereIn('parent_id', $frontier)->get()
                ->reject(fn (self $child): bool => isset($visited[$child->getKey()]));

            foreach ($children as $child) {
                $visited[$child->getKey()] = true;
                $descendants->push($child);
            }

            $frontier = $children->modelKeys();
        }

        return $descendants;
    }

    /**
     * Whether making `$parentId` this entity's parent would close a loop.
     */
    public function wouldCreateCycleWith(?string $parentId): bool
    {
        if ($parentId === null || ! $this->exists) {
            return false;
        }

        return $parentId === $this->getKey() || $this->descendants()->contains(fn (self $entity): bool => $entity->getKey() === $parentId);
    }

    /**
     * A portal is served only for an active entity with a tenant attached.
     */
    public function isPortalEnabled(Portal $portal): bool
    {
        return $this->is_active && $this->tenant_id !== null && (bool) $this->getAttribute($portal->enabledColumn());
    }

    /**
     * @return list<Portal>
     */
    public function enabledPortals(): array
    {
        return array_values(array_filter(Portal::cases(), fn (Portal $portal): bool => $this->isPortalEnabled($portal)));
    }
}
