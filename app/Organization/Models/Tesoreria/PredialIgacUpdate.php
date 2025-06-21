<?php

namespace App\Organization\Models\Tesoreria;

use App\Models\OrganizationUser;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredialIgacUpdate extends Model
{
    protected $guarded = [];
    protected $appends = ['readable_type'];
    protected $hidden = ['file'];

    public function ReadableType(): Attribute
    {
        return new Attribute(
            get: fn () => match ($this->type) {
                'r1' => 'IGAC Anual R1',
                'res' => 'Resolución IGAC',
                default => 'Desconocido'
            }
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function predial_igac_update_details(): HasMany
    {
        return $this->hasMany(PredialIgacUpdateDetail::class);
    }
}
