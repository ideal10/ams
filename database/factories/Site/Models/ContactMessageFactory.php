<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\ContactMessage;
use App\Site\Models\PrivacyPolicyVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    protected $model = ContactMessage::class;

    /**
     * An unread message, sent before the form asked for the data policy.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'organization' => 'Alcaldía de '.fake()->city(),
            'phone' => '3'.fake()->numerify('#########'),
            'email' => fake()->safeEmail(),
            'message' => fake()->sentence(),
            'ip_address' => fake()->ipv4(),
            'user_agent' => 'Mozilla/5.0',
        ];
    }

    public function unread(): static
    {
        return $this->state(fn (array $attributes): array => ['read_at' => null]);
    }

    public function read(): static
    {
        return $this->state(fn (array $attributes): array => ['read_at' => now()]);
    }

    /**
     * Sent accepting this version of the data policy (a new published one by default).
     */
    public function acceptingPolicy(?PrivacyPolicyVersion $version = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'privacy_policy_version_id' => $version?->id ?? PrivacyPolicyVersion::factory()->published(),
            'privacy_accepted_at' => now(),
        ]);
    }
}
