<?php

namespace App\Organization\Models\Tesoreria;

use App\Models\OrganizationUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class VigenciaUnidadMonetaria extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'vigencia',
        'unidad_monetaria_id',
        'valor',
        'user_id'
    ];

    protected $casts = [
        'valor' => 'float'
    ];

    /**
     * Get the user that owns the VigenciaUnidadMonetaria
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the unidad_monetaria that owns the VigenciaUnidadMonetaria
     */
    public function unidad_monetaria(): BelongsTo
    {
        return $this->belongsTo(UnidadMonetaria::class);
    }
}
