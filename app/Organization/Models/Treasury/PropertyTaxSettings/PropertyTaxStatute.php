<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\InYearRangeScope;

/**
 * Property Tax Statute
 *
 * @property int $id
 * @property string $name
 * @property int $applies_from_year
 * @property int|null $applies_to_year
 * @property int $minimum_tax_amount
 * @property float|null $admin_fee_amount Amount of the administrative fee
 * @property \Illuminate\Support\Collection<\App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting> $rate_settings
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxStatute extends Model
{
    use HasFactory, SoftDeletes, InYearRangeScope;

    protected $guarded = [];
}
