<?php

namespace App\Private\Models\HumanResources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollSheetEntry extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function payrollSheet(): BelongsTo
    {
        return $this->belongsTo(PayrollSheet::class);
    }
}
