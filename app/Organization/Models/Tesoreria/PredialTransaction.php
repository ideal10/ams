<?php

namespace App\Organization\Models\Tesoreria;

use App\Organization\Models\Tesoreria\FacturaPredial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PredialTransaction extends Model
{
    protected $fillable = ['factura_predial_id'];

    protected function casts(): array
    {
        return [
            'data_transaction' => 'array',
            'data_webhook' => 'array'
        ];
    }

    public function facturaPredial(): BelongsTo
    {
        return $this->belongsTo(FacturaPredial::class);
    }
}
