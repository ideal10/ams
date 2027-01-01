<?php

namespace Database\Factories\Office\Models\Treasury;

use App\Office\Models\Treasury\IcaPayment;
use App\Office\Support\LocalDate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IcaPayment>
 */
class IcaPaymentFactory extends Factory
{
    protected $model = IcaPayment::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'financiero_liquidation_id' => $this->faker->unique()->numberBetween(1, 999999),
            'taxpayer_identification' => (string) $this->faker->numerify('9########'),
            'fiscal_year' => LocalDate::at()->year - 1,
            'installment' => 1,
            'installments' => 1,
            'amount' => 1000000,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => ['paid_at' => now()]);
    }
}
