<?php

namespace App\Site\Models;

use App\Enums\EntityLinkKind;
use App\Models\Concerns\AuditsChanges;
use App\Models\Entity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Another system an entity uses (its website, ...), listed in the Site and
 * Admin directories. Financiero and AMS are not stored here: their URLs are
 * built from the entity's subdomain.
 *
 * @property int $id
 * @property string $entity_id
 * @property EntityLinkKind $kind
 * @property string $name
 * @property string $href
 * @property int|null $client_id
 * @property int $order
 */
class EntityLink extends Model
{
    use AuditsChanges, HasFactory;

    protected $fillable = [
        'entity_id',
        'kind',
        'name',
        'href',
        'client_id',
        'order',
    ];

    protected function casts(): array
    {
        return [
            'kind' => EntityLinkKind::class,
            'order' => 'integer',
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
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function auditLabel(): string
    {
        $entity = $this->entity()->value('name');

        return $entity ? "{$this->name} ({$entity})" : $this->name;
    }

    /**
     * Bare host of the link (e.g. "elcalvario.ideal-10.com"), for display.
     */
    public function host(): string
    {
        return parse_url($this->href, PHP_URL_HOST) ?: $this->href;
    }
}
