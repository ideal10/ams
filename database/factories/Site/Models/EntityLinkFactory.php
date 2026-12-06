<?php

namespace Database\Factories\Site\Models;

use App\Enums\EntityLinkKind;
use App\Models\Entity;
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
            'kind' => EntityLinkKind::Website,
            'name' => fake()->company(),
            'href' => fake()->url(),
        ];
    }
}
