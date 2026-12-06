<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Entity;
use App\Site\Models\Concerns\HasManualOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Client extends Model
{
    use AuditsChanges, HasFactory, HasManualOrder;

    protected $fillable = [
        'name',
        'img',
        'original_name',
        'extra',
        'order',
    ];

    protected $casts = [
        'extra' => 'boolean',
        'order' => 'integer',
    ];

    /** Public URL of the logo; `img` holds its path on the "public" disk. */
    protected function imgUrl(): Attribute
    {
        return Attribute::get(fn () => $this->img ? Storage::disk('public')->url($this->img) : null);
    }

    public function deleteImgFile(): void
    {
        if ($this->img) {
            Storage::disk('public')->delete($this->img);
        }
    }

    /**
     * Entities showing this client's logo when they have none of their own.
     *
     * @return HasMany<Entity, $this>
     */
    public function entities(): HasMany
    {
        return $this->hasMany(Entity::class);
    }

    /**
     * Product links showing this client's logo.
     *
     * @return HasMany<EntityLink, $this>
     */
    public function entityLinks(): HasMany
    {
        return $this->hasMany(EntityLink::class);
    }

    /**
     * Names of the entities and product links that show this client's logo
     * and lose it if the client is deleted (client_id is nulled on delete).
     *
     * @return list<string>
     */
    public function logoUsers(): array
    {
        return [
            ...$this->entities->pluck('name'),
            ...$this->entityLinks->map(fn (EntityLink $link) => "{$link->name} ({$link->entity?->name})"),
        ];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order');
    }

    /**
     * Clients shown in the home page grid (excludes ticker-only "extra" clients).
     */
    public function scopeHome(Builder $query): Builder
    {
        return $query->where('extra', false);
    }
}
