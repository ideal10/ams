<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\Property;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Property Tax Clearance Certificate
 *
 * This model represents a property tax clearance certificate
 * It is used to manage and track the issuance of tax clearance certificates for properties
 *
 * @property string $id
 * @property string|null $property_id
 * @property int|null $consecutive The consecutive number of the clearance certificate
 * @property CarbonInterface|null $valid_until The date through which the property is certified paid
 * @property string|null $purpose Free-text statement of what the certificate is valid for
 * @property string|null $cash_receipt_number Financiero cash receipt (recibo de caja) with which the municipality charged the certificate
 * @property string|null $ip
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ClearanceCertificate extends Model
{
    use HasConsecutive, HasFactory, HasUlids, LogsActivity, SearchesByProperty, SoftDeletes;

    protected $table = 'property_tax_clearance_certificates';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'valid_until' => 'datetime',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['purpose', 'valid_until', 'cash_receipt_number'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
