<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\ProductModule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductModule>
 */
class ProductModuleFactory extends Factory
{
    protected $model = ProductModule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Módulo de '.fake()->unique()->words(2, true),
            'body' => fake()->sentence(),
            'icon' => 'settings',
            'wide' => false,
            'content' => fake()->paragraph(),
        ];
    }
}
