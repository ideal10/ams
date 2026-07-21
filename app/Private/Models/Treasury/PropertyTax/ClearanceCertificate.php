<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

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
 * @property string|null $ip
 * @property string|null $private_user_id The staff user who issued the certificate
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ClearanceCertificate extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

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

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class, 'private_user_id');
    }
}
