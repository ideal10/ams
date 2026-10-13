<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Enums\Treasury\PropertyTax\RateSettingType;
use App\Traits\HasActiveState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Property Tax Concept
 *
 * A taxable concept/charge line item (e.g. property, fire department,
 * environmental, street lighting). Holds the identity and rules that stay
 * stable across time (statute, discount/interest flags, parent linkage,
 * caps); the time-windowed value(s) it applies live on {@see ConceptRate}.
 *
 * @property int $id
 * @property bool $is_active
 * @property string $type The type of tax (e.g., property, fire_department, environmental, street_lightning)
 * @property Money|null $min_value The minimum result value for the rate
 * @property bool $has_incentive_discount
 * @property bool $has_interest
 * @property bool $has_interest_discount
 * @property Statute $statute
 * @property Collection<ConceptRate> $rates
 * @property Collection<ConceptCap> $caps
 * @property Concept|null $parent Apply this rate to the result of this parent concept
 * @property int $statute_id
 * @property int|null $parent_concept_id
 * @property string|null $parent_concept_type
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Concept extends Model
{
    use AuditsChanges, HasActiveState, HasFactory;

    protected $table = 'property_tax_concepts';

    protected $appends = [
        'type_label',
    ];

    protected $fillable = [
        'type',
        'min_value',
        'has_incentive_discount',
        'has_interest',
        'has_interest_discount',
        'statute_id',
        'parent_concept_id',
        'parent_concept_type',
    ];

    /**
     * The {@see ConceptRate} resolved as applicable for the record currently
     * being calculated. Set explicitly by the calculation pipeline via
     * withResolvedRate() — a plain PHP property (not an Eloquent attribute
     * or relation) so it can never be populated by an accidental lazy-load
     * of "some" rate for the wrong fiscal year/month.
     */
    public ?ConceptRate $resolvedRate = null;

    protected function casts(): array
    {
        return [
            'min_value' => MoneyCast::class,
        ];
    }

    public function statute(): BelongsTo
    {
        return $this->belongsTo(Statute::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ConceptRate::class, 'concept_id');
    }

    public function caps(): BelongsToMany
    {
        return $this->belongsToMany(
            ConceptCap::class,
            'property_tax_concept_applied_caps',
            'concept_id',
            'concept_cap_id'
        )->orderBy('property_tax_concept_caps.priority');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_concept_id');
    }

    protected function typeLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => RateSettingType::tryFrom($this->type)?->label() ?? $this->type,
        );
    }

    /**
     * Returns a clone carrying the resolved rate, rather than mutating $this — Concept
     * instances are cached and reused across records in a batch (see
     * PropertyTaxCalculationContextResolver::$propertyConceptCache), and each record's
     * CalculationContext needs its own resolvedRate. Mutating $this would let the last
     * record resolved in a batch overwrite the rate seen by every earlier one sharing
     * the same statute.
     */
    public function withResolvedRate(ConceptRate $rate): static
    {
        $clone = clone $this;
        $clone->resolvedRate = $rate;

        return $clone;
    }

    public function requireResolvedRate(): ConceptRate
    {
        return $this->resolvedRate
            ?? throw new LogicException("Concept #{$this->id} ({$this->type}) has no resolved ConceptRate attached; the calculation pipeline must call withResolvedRate() before calculating.");
    }
}
