<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\HelpModule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HelpModule>
 */
class HelpModuleFactory extends Factory
{
    protected $model = HelpModule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Módulo '.fake()->unique()->words(2, true),
        ];
    }
}
