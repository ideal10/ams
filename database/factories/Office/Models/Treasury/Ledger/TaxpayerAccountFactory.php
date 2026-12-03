<?php

namespace Database\Factories\Office\Models\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxpayerAccount>
 */
class TaxpayerAccountFactory extends Factory
{
    protected $model = TaxpayerAccount::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'taxpayer_identification' => (string) $this->faker->unique()->numerify('9########'),
            'tax_type' => TaxType::PROPERTY_TAX,
            'taxpayer_name' => $this->faker->name(),
        ];
    }

    public function ica(): static
    {
        return $this->state(fn () => ['tax_type' => TaxType::ICA]);
    }
}
