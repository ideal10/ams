<?php

namespace Database\Factories\Office\Models\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\ConceptBase;
use App\Office\Enums\Treasury\IcaTax\ConceptRounding;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Models\Treasury\IcaTax\Concept;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Concept>
 */
class ConceptFactory extends Factory
{
    protected $model = Concept::class;

    /**
     * An active concept Financiero confirmed, on line 24.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->bothify('concept-####'),
            'name' => mb_strtoupper($this->faker->words(2, true)),
            'form_line' => FormLine::SECURITY_SURCHARGE,
            'base' => ConceptBase::ICA_TAX,
            'rounding' => ConceptRounding::NEAREST_THOUSAND,
            'financiero_code' => $this->faker->unique()->numerify('9#'),
            'is_active' => true,
            'financiero_account_confirmed_at' => now(),
        ];
    }

    /**
     * With one rate, from the given year on.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function withRate(string $rate, int $divisor = 100, array $attributes = []): static
    {
        return $this->afterCreating(fn (Concept $concept) => $concept->rates()->create([
            'valid_from_year' => 2020,
            'rate' => $rate,
            'divisor' => $divisor,
            ...$attributes,
        ]));
    }
}
