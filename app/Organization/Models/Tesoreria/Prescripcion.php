<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prescripcion extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'data' => 'array'
    ];

    /**
     * Get the factura predial that owns the prescripcion.
     */
    public function facturaPredial(): BelongsTo
    {
        return $this->belongsTo(FacturaPredial::class);
    }
}
