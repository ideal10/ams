<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasManualOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A group of help articles, usually one Financiero module (Contabilidad,
 * Tesorería…). `financiero_module_id` is Financiero's `modulos.id_modulo`:
 * Financiero shows a user only the help of the modules they can open. A
 * module without it is general help, shown to everyone.
 */
class HelpModule extends Model
{
    use AuditsChanges, CentralConnection, HasFactory, HasManualOrder;

    protected $fillable = [
        'name',
        'financiero_module_id',
        'order',
    ];

    protected $casts = [
        'financiero_module_id' => 'integer',
        'order' => 'integer',
    ];

    /** @return HasMany<HelpArticle, $this> */
    public function articles(): HasMany
    {
        return $this->hasMany(HelpArticle::class);
    }

    /**
     * @param  Builder<HelpModule>  $query
     * @return Builder<HelpModule>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order')->orderBy('id');
    }
}
