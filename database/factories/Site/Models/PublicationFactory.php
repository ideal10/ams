<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\Publication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Publication>
 */
class PublicationFactory extends Factory
{
    protected $model = Publication::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Aviso '.fake()->unique()->words(2, true),
            'content' => fake()->paragraph(),
            'starts_on' => Publication::today(),
        ];
    }
}
