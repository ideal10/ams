<?php

namespace Database\Factories;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<AdminUser>
 */
class AdminUserFactory extends Factory
{
    protected $model = AdminUser::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->userName(),
            'name' => fake()->name(),
            'password' => Hash::make('password'),
        ];
    }

    /**
     * An account with an email, where password-recovery and notification mail goes.
     */
    public function withEmail(?string $email = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'email' => $email ?? fake()->unique()->safeEmail(),
        ]);
    }

    /**
     * An account still on the temporary password another admin generated.
     */
    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes): array => [
            'must_change_password' => true,
        ]);
    }
}
