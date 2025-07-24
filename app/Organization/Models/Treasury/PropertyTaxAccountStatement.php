<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Property Tax Account Statement
 *
 * @property int $id
 * @property array $years Years for which the statement was generated.
 * @property \Illuminate\Support\Carbon $valid_before Valid before date for the statement.
 * @property string $ip The IP address from which the statement was generated.
 * @property \Illuminate\Support\Collection $assessments Property tax assessments associated with this statement.
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxAccountStatement extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['years' => 'array'];
    }

    public function assessments()
    {
        return $this->morphToMany(PropertyTaxAssessment::class, 'property_tax_assessable');
    }
}
