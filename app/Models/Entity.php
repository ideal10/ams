<?php

namespace App\Models;

use App\Enums\Portal;
use App\Models\Concerns\AuditsChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
 * @property string|null $code
 * @property bool $is_active
 * @property bool $is_office_enabled
 * @property bool $is_counter_enabled
 * @property array{logo?: string|null, primary_color?: string|null, secondary_color?: string|null}|null $branding
 */
class Entity extends Model
{
    use AuditsChanges, CentralConnection, HasFactory, HasUlids;

    protected $fillable = [
        'tenant_id',
        'parent_id',
        'entity_level_id',
        'name',
        'slug',
        'code',
        'is_active',
        'is_office_enabled',
        'is_counter_enabled',
        'branding',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_office_enabled' => 'boolean',
            'is_counter_enabled' => 'boolean',
            'branding' => 'array',
        ];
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
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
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
