<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Enums\Treasury\PropertyTax\ConceptRateFilterType;
use App\Private\Models\Treasury\PropertyTax\ConceptRateFilter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConceptRateFilter>
 */
class ConceptRateFilterFactory extends Factory
{
    protected $model = ConceptRateFilter::class;

    public function definition(): array
    {
        return [
            'type' => ConceptRateFilterType::STRATUM_MATCHES,
            'values' => [1, 2, 3],
        ];
    }

    public function stratumMatches(array $strata = [1, 2, 3]): static
    {
        return $this->state([
            'type' => ConceptRateFilterType::STRATUM_MATCHES,
            'values' => $strata,
        ]);
    }

    public function economicDestinationCodeMatches(array $codes = ['R']): static
    {
        return $this->state([
            'type' => ConceptRateFilterType::ECONOMIC_DESTINATION_CODE_MATCHES,
            'values' => $codes,
        ]);
    }
}
