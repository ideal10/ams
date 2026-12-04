<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasLogo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntityLink extends Model
{
    use AuditsChanges, HasFactory, HasLogo;

    protected $fillable = [
        'entity_id',
        'name',
        'href',
        'client_id',
        'logo',
        'order',
    ];

    protected $casts = [
        'order' => 'integer',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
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
