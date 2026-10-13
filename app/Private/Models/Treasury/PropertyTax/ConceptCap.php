<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Enums\Treasury\PropertyTax\ConceptCapType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Concept Cap
 *
 * @property int $id
 * @property string $name
 * @property ConceptCapType $type
 * @property array $values
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ConceptCap extends Model
{
    use AuditsChanges, HasFactory, SoftDeletes;

    protected $table = 'property_tax_concept_caps';

    protected $fillable = ['type', 'values', 'priority'];

    protected function casts(): array
    {
        return [
            'type' => ConceptCapType::class,
            'values' => 'array',
            'priority' => 'integer',
        ];
    }

    public function concepts(): BelongsToMany
    {
        return $this->belongsToMany(
            Concept::class,
            'property_tax_concept_applied_caps',
            'concept_cap_id',
            'concept_id'
        );
    }
}
