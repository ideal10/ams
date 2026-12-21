<?php

namespace Database\Factories\Office\Models\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\TaxpayerRegime;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Taxpayer>
 */
class TaxpayerFactory extends Factory
{
    protected $model = Taxpayer::class;

    /**
     * An active ordinary-regime taxpayer, a local party.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'party_id' => PartyFactory::new(),
            'registration_number' => $this->faker->unique()->numerify('RIT-#####'),
            'regime' => TaxpayerRegime::ORDINARY,
            'status' => TaxpayerStatus::ACTIVE,
            'registered_on' => now()->subYears(2)->toDateString(),
        ];
    }
}
