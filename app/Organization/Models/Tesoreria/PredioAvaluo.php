<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PredioAvaluo extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'vigencia',
        'pagado',
        'valor_avaluo',
        'tasa_por_mil'
    ];

    public function predio(): BelongsTo
    {
        return $this->belongsTo(Predio::class);
    }
}
