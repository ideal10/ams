<?php

namespace App\Organization\Models\Tesoreria;

use App\Models\OrganizationUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EstadoCuenta extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'data' => 'array'
    ];

    /**
     * Get the user that owns the EstadoCuenta.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
