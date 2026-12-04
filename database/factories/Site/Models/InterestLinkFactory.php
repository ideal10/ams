<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\InterestLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InterestLink>
 */
class InterestLinkFactory extends Factory
{
    protected $model = InterestLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'url' => fake()->url(),
            'active' => true,
        ];
    }
}
