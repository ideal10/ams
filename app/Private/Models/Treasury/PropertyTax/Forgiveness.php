<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Forgiveness
 *
 * This model represents a tax forgiveness record for property taxes.
 * It is used to manage and track tax forgiveness applications and their statuses.
 *
 * @property int $id
 * @property string $reason The reason for the tax forgiveness.
 * @property int $invoice The property tax invoice associated with this forgiveness.
 * @property int $property_tax_invoice_id The ID of the property tax invoice associated with this forgiveness.
 * @property string|null $ip The IP address from which the forgiveness was requested.
 * @property CarbonInterface|null $forgiven_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Forgiveness extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'property_tax_forgiveness';

    protected $fillable = ['reason', 'property_tax_invoice_id'];

    protected $casts = ['forgiven_at' => 'datetime'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
