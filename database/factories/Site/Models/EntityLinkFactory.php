<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\Entity;
use App\Site\Models\EntityLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EntityLink>
 */
class EntityLinkFactory extends Factory
{
    protected $model = EntityLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_id' => Entity::factory(),
            'name' => fake()->company(),
            'href' => fake()->url(),
        ];
    }
}
