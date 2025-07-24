<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Data Import Result Detail
 *
 * This model stores the data of the import result line by line.
 *
 * @property int $id
 * @property \App\Organization\Models\Treasury\PropertyDataImportResult $import_result The associated property data import result.
 * @property int $property_data_import_result_id ID of the associated property data import result.
 * @property int $line Line number in the file.
 * @property string|null $exception Error message if any.
 * @property \Illuminate\Support\Carbon|null $date Specified date of the line.
 * @property string|null $cadastral_code Cadastral code of the property.
 * @property string|null $property_type Type of property.
 * @property string|null $owner_order Order of the property owner.
 * @property string|null $owner_total Total owners of the property.
 * @property string|null $stratum Stratum of the property.
 * @property string|null $owner_name Name of the property owner.
 * @property string|null $document_type Type of document of the owner.
 * @property string|null $document Document number of the owner.
 * @property string|null $address Address of the property.
 * @property string|null $economic_destination Economic destination code of the property.
 * @property float|null $hectares Hectares of the property.
 * @property float|null $square_meters Square meters of the property.
 * @property float|null $constructed_area Constructed area of the property.
 * @property float|null $appraisal_value Appraisal value of the property.
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyDataImportResultDetail extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'property_data_import_result_id'];

    public function import_result(): BelongsTo
    {
        return $this->belongsTo(PropertyDataImportResult::class);
    }
}
