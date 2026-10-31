<?php

namespace App\Private\Models\Treasury\ICATax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Enums\Treasury\ICATax\ConceptType;
use App\Traits\HasActiveState;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * ICA Tax Concept
 *
 * @property int $id
 * @property bool $is_active
 * @property string $type The tipo_impuesto category (commercial, industrial, services)
 * @property float $value The tax rate value
 * @property int $applies_from_year
 * @property int|null $applies_to_year
 * @property string|null $legacy_concept_code The tesoingresos_ica_det `concepto` code, for non-primary concepts
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Concept extends Model
{
    use AuditsChanges, HasActiveState, HasFactory, InYearRangeScope;

    protected $table = 'ica_tax_concepts';

    protected $appends = [
        'type_label',
    ];

    protected $fillable = [
        'is_active',
        'type',
        'value',
        'applies_from_year',
        'applies_to_year',
        'legacy_concept_code',
    ];

    protected function typeLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => ConceptType::tryFrom($this->type)?->label() ?? $this->type,
        );
    }
}
