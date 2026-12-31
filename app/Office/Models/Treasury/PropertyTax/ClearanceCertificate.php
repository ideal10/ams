<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasAnnulment;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 * @property string|null $created_by ID of the Private user who created this certificate
 * @property string|null $ip
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ClearanceCertificate extends Model
{
    use AuditsChanges, HasAnnulment, HasConsecutive, HasFactory, HasUlids, SearchesByProperty;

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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'created_by');
    }

    public function auditedAttributes(): array
    {
        return ['purpose', 'valid_until', 'cash_receipt_number', 'annulled_at'];
    }
}
