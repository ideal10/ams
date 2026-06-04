<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Clearance Certificate
 *
 * This model represents a property tax clearance certificate.
 * It is used to manage and track the issuance of tax clearance certificates for properties.
 *
 * @property int $id
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ClearanceCertificate extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'property_tax_clearance_certificates';

    protected $guarded = [];
}
