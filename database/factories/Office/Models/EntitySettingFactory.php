<?php

namespace Database\Factories\Office\Models;

use App\Office\Models\EntitySetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EntitySetting>
 */
class EntitySettingFactory extends Factory
{
    protected $model = EntitySetting::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department' => $this->faker->company(),
            'entity' => $this->faker->company(),
            'identification_number' => $this->faker->ean13(),
            'slogan' => $this->faker->sentence(),
            'address' => $this->faker->address(),
            'email' => $this->faker->safeEmail(),
            'website' => $this->faker->url(),
            'phone_number' => $this->faker->phoneNumber(),
            'bank_account' => $this->faker->bankAccountNumber(),
        ];
    }

    /**
     * No values configured yet.
     */
    public function blank(): static
    {
        return $this->state(fn (): array => array_fill_keys(array_keys($this->definition()), null));
    }
}
