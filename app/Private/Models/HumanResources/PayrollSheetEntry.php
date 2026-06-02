<?php

namespace App\Private\Models\HumanResources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollSheetEntry extends Model
{
    public $timestamps = false;

    protected $table = 'hum_operadores_planillas_det';

    protected $guarded = [];

    public function payrollSheet(): BelongsTo
    {
        return $this->belongsTo(PayrollSheet::class, 'raw_planilla_id');
    }
}
