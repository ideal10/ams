<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tesoreciboelectronico extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'ip',
        'data',
        'factura_id',
        'cuentabanco',
        'total',
        'estado',
        'descripcion',
        'tercero',
        'user_id'
    ];

    public function recibo_electronico_det(): BelongsTo
    {
        return $this->belongsTo(Tesoreciboelectronico_det::class);
    }
}
