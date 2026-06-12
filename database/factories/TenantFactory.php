<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'entity' => $this->faker->company(),
            'department' => $this->faker->company(),
            'identification_number' => $this->faker->ean13(),
            'slogan' => $this->faker->sentence(),
            'address' => $this->faker->address(),
            'email' => $this->faker->safeEmail(),
            'website' => $this->faker->url(),
            'phone_number' => $this->faker->phoneNumber(),
            'bank_account' => $this->faker->bankAccountNumber(),
        ];
    }
}
