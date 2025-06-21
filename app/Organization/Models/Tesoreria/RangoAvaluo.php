<?php

// TODO: Check para revisar si es desde o hasta el infinito

namespace App\Organization\Models\Tesoreria;

use App\Models\OrganizationUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RangoAvaluo extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'desde',
        'hasta',
        'unidad_monetaria_id',
        'user_id'
    ];

    /**
     * Get the user that owns the RangoAvaluo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the unidad monetaria that owns the RangoAvaluo
     */
    public function unidad_monetaria(): BelongsTo
    {
        return $this->belongsTo(UnidadMonetaria::class);
    }
}
