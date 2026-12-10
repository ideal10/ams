<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Entity>
 */
class EntityFactory extends Factory
{
    protected $model = Entity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'code' => null,
            'is_active' => true,
            'is_listed' => false,
            'is_office_enabled' => false,
            'is_counter_enabled' => false,
            'branding' => null,
        ];
    }

    /**
     * Attach an existing tenant and enable both of its portals.
     */
    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenant->getKey(),
            'is_office_enabled' => true,
            'is_counter_enabled' => true,
        ]);
    }

    /**
     * Shown in the public Site directory.
     */
    public function listed(): static
    {
        return $this->state(fn (): array => ['is_listed' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
