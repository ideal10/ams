<?php

namespace App\Organization\Models\GestionHumana;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HumOperadoresPlanillasDet extends Model
{
    public $timestamps = false;
    protected $table = 'hum_operadores_planillas_det';
    protected $guarded = [];

    public function raw_planilla(): BelongsTo
    {
        return $this->belongsTo(RawPlanilla::class);
    }
}
