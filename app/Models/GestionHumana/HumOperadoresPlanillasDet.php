<?php

namespace App\Models\GestionHumana;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class HumOperadoresPlanillasDet extends Model
{
    use SoftDeletes;

    public $timestamps = false;
    protected $table = 'hum_operadores_planillas_det';
    protected $guarded = [];
    protected $appends = ['is_trashed'];

    protected function isTrashed(): Attribute
    {
        return new Attribute(
            get: fn () => $this->trashed(),
        );
    }

    public function raw_planilla(): BelongsTo
    {
        return $this->belongsTo(RawPlanilla::class);
    }
}
