<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Services\Identity\DocumentNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdentityFinancieroUser>
 */
class IdentityFinancieroUserFactory extends Factory
{
    protected $model = IdentityFinancieroUser::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_id' => Entity::factory(),
            'financiero_user_id' => $this->faker->unique()->numberBetween(2, 1_000_000),
            'document' => (string) $this->faker->unique()->numberBetween(10_000_000, 99_999_999),
            'document_number' => fn (array $attributes): ?string => DocumentNumber::normalize($attributes['document']),
            'username' => strtoupper($this->faker->unique()->lexify('????????')),
            'name' => $this->faker->name(),
            'email' => $this->faker->safeEmail(),
            'is_active' => true,
            'imported_at' => now(),
        ];
    }

    public function linkedTo(IdentityAccount $account): static
    {
        return $this->state(fn (): array => [
            'identity_account_id' => $account->getKey(),
            'linked_at' => now(),
            'linked_by' => IdentityFinancieroUser::LINKED_BY_PASSWORD,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
