<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * @extends Factory<Domain>
 */
class DomainFactory extends Factory
{
    protected $model = Domain::class;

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
