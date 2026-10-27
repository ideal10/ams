<?php

namespace App\Private\Models\Treasury\PropertyTax\Concerns;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * A document that ends fiscal years' debt without a payment (forgiveness,
 * exoneration, exemption). Its amounts come from the assessments it is linked to
 * through `property_tax_assessments_documents`, and the years it ended are the
 * `PropertyRecord`s pointing to it through `settled_by`.
 *
 * @mixin Model
 */
trait SettlesPropertyRecords
{
    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }

    public function settled_records(): MorphMany
    {
        return $this->morphMany(PropertyRecord::class, 'settled_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class, 'created_by');
    }
}
