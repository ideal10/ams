<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PredioPropietario extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'created_at',
        'orden',
        'tipo_documento',
        'documento',
        'nombre_propietario'
    ];

    public function predio(): BelongsTo
    {
        return $this->belongsTo(Predio::class);
    }
}
