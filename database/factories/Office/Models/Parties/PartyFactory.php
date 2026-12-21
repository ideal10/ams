<?php

namespace Database\Factories\Office\Models\Parties;

use App\Enums\IdType;
use App\Office\Enums\Parties\PersonType;
use App\Office\Models\Parties\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
{
    protected $model = Party::class;

    /**
     * A local natural person, not yet in Financiero.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = mb_strtoupper($this->faker->firstName());
        $surname = mb_strtoupper($this->faker->lastName());

        return [
            'identification_type' => IdType::CC,
            'identification_number' => $this->faker->unique()->numerify('##########'),
            'person_type' => PersonType::Natural,
            'name' => "{$firstName} {$surname}",
            'first_name' => $firstName,
            'first_surname' => $surname,
            'address' => mb_strtoupper($this->faker->streetAddress()),
            'email' => $this->faker->safeEmail(),
            'is_taxpayer' => true,
            'is_active' => true,
        ];
    }

    public function legal(): static
    {
        return $this->state(function (): array {
            $company = mb_strtoupper($this->faker->company());

            return [
                'identification_type' => IdType::NIT,
                'identification_number' => $this->faker->unique()->numerify('9########'),
                'verification_digit' => (string) $this->faker->randomDigit(),
                'person_type' => PersonType::Legal,
                'name' => $company,
                'first_name' => null,
                'first_surname' => null,
                'business_name' => $company,
            ];
        });
    }

    /**
     * Copied from Financiero, with the given fingerprint there.
     */
    public function linked(string $fingerprint = 'f', int $financieroId = 1): static
    {
        return $this->state(fn (): array => [
            'financiero_id' => $financieroId,
            'financiero_linked_at' => now(),
            'financiero_fingerprint' => str_pad($fingerprint, 64, '0'),
            'financiero_synced_at' => now(),
        ]);
    }
}
