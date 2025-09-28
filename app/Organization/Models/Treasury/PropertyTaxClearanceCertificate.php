<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Clearance Certificate
 *
 * This model represents a property tax clearance certificate.
 * It is used to manage and track the issuance of tax clearance certificates for properties.
 *
 * @property int $id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxClearanceCertificate extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];
}
