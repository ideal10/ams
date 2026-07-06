<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Enums\Treasury\PropertyTax\RateFilterType;
use App\Private\Models\Treasury\PropertyTax\RateFilter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RateFilter>
 */
class RateFilterFactory extends Factory
{
    protected $model = RateFilter::class;

    public function definition(): array
    {
        return [
            'type' => RateFilterType::STRATUM_MATCHES,
            'values' => [1, 2, 3],
        ];
    }

    public function stratumMatches(array $strata = [1, 2, 3]): static
    {
        return $this->state([
            'type' => RateFilterType::STRATUM_MATCHES,
            'values' => $strata,
        ]);
    }

    public function economicDestinationCodeMatches(array $codes = ['R']): static
    {
        return $this->state([
            'type' => RateFilterType::ECONOMIC_DESTINATION_CODE_MATCHES,
            'values' => $codes,
        ]);
    }
}
