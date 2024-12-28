<?php

namespace App\Models\Tesoreria;

use App\Models\Tesoreria\FacturaPredial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids;

class PredialTransaction extends Model
{
    use HasVersion7Uuids;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'uuid',
        'status',
        'factura_predial_id',
        'data_transaction',
        'data_webhook'
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'data_transaction' => 'array',
        'data_webhook' => 'array'
    ];

    /**
     * Get the factura predial that owns the predial transaction.
     */
    public function facturaPredial(): BelongsTo
    {
        return $this->belongsTo(FacturaPredial::class);
    }
}
