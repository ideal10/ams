<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\FacturaPredial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Tax Payment Transaction
 *
 * This model represents a transaction related to property tax payments.
 * It is used to store information about payment transactions, including
 * the associated property tax invoice.
 */
class PaymentTransaction extends Model
{
    protected $fillable = ['factura_predial_id'];

    protected function casts(): array
    {
        return [
            'data_transaction' => 'array',
            'data_webhook' => 'array'
        ];
    }
}
