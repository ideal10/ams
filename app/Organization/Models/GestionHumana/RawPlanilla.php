<?php

namespace App\Organization\Models\GestionHumana;

use App\Organization\Enums\GestionHumana\OperadorPlanilla;
use App\Organization\Models\OrganizationUser;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RawPlanilla extends Model
{
    use HasTimestamps, SoftDeletes;

    protected $fillable = [
        'filename',
        'path',
        'vigencia',
        'mes',
        'operador',
        'user_id',
    ];
    protected $appends = ['is_trashed'];

    protected function casts(): array
    {
        return ['operador' => OperadorPlanilla::class];
    }

    public function IsTrashed(): Attribute
    {
        return new Attribute(
            get: fn () => $this->trashed(),
        );
    }

    public function hum_operadores_planillas_dets(): HasMany
    {
        return $this->hasMany(HumOperadoresPlanillasDet::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(OrganizationUser::class);
    }
}
