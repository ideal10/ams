<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Enums\Treasury\PropertyTax\ConceptRateFilterType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Concept Rate Filter
 *
 * @property int $id
 * @property string $name
 * @property ConceptRateFilterType $type
 * @property array $values
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ConceptRateFilter extends Model
{
    use AuditsChanges, HasFactory, SoftDeletes;

    protected $table = 'property_tax_concept_rate_filters';

    protected $fillable = ['type', 'values'];

    protected function casts(): array
    {
        return [
            'type' => ConceptRateFilterType::class,
            'values' => 'array',
        ];
    }

    public function conceptRates(): BelongsToMany
    {
        return $this->belongsToMany(
            ConceptRate::class,
            'property_tax_concept_rate_applied_filters',
            'concept_rate_filter_id',
            'concept_rate_id'
        );
    }
}
