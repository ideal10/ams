<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdentityAccessRequest>
 */
class IdentityAccessRequestFactory extends Factory
{
    protected $model = IdentityAccessRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'identity_account_id' => IdentityAccount::factory(),
            'entity_id' => Entity::factory(),
            'message' => $this->faker->sentence(),
            'status' => IdentityAccessRequest::PENDING,
            'expires_at' => now()->addDays(IdentityAccessRequest::DAYS_OPEN),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }
}
