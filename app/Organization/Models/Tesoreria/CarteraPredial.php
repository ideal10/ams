<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\OrganizationUser;

class CarteraPredial extends Model
{
    protected $fillable = ['min_deuda', 'rurales', 'urbanos'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
