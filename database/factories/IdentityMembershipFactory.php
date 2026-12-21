<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityMembership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdentityMembership>
 */
class IdentityMembershipFactory extends Factory
{
    protected $model = IdentityMembership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'identity_account_id' => IdentityAccount::factory(),
            'entity_id' => Entity::factory(),
            'office_user_id' => null,
            'roles' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
