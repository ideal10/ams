<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacturasMasivas extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $table = 'facturas_masivas';

    public function infoPredio()
    {
        return $this->belongsTo(PredioInformacion::class, 'predio_id', 'predio_id')
                   ->orderByDesc('created_at');
    }

}
