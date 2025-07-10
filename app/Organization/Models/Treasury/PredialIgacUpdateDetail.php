<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PredialIgacUpdateDetail extends Model
{
    protected $guarded = [];

    public function predial_igac_update(): BelongsTo
    {
        return $this->belongsTo(PredialIgacUpdate::class);
    }
}
