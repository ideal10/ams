<?php

namespace App\Models\Tesoreria;

use App\Models\Tesoreria\FacturaPredial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids;

class PredialTransaction extends Model
{
    use HasVersion7Uuids;

    protected $primaryKey = 'uuid';

    protected $fillable = [
        'uuid',
        'status',
        'amount',
        'factura_predial_id',
        'payment_provider',
        'data_transaction',
        'data_webhook'
    ];

    protected function casts(): array
    {
        return [
            'data_transaction' => 'array',
            'data_webhook' => 'array'
        ];
    }

    public function getRouteKeyName(): string
    {
        return $this->primaryKey;
    }

    public function facturaPredial(): BelongsTo
    {
        return $this->belongsTo(FacturaPredial::class);
    }
}
