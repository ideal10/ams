<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Stancl\Tenancy\Database\Models\Domain
 */
class DomainFactory extends Factory
{
    protected $model = \Stancl\Tenancy\Database\Models\Domain::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'domain' => explode('.', $this->faker->domainName())[0],
        ];
    }
}
