<?php

namespace Database\Factories\Private\Models;

use App\Private\Authorization\PermissionCatalogSynchronizer;
use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\Authorization\Role;
use App\Private\Models\PrivateUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<PrivateUser>
 */
class PrivateUserFactory extends Factory
{
    protected $model = PrivateUser::class;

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
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Staff users are super admins unless the test says otherwise, so tests
     * that are not about authorization keep full access.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (PrivateUser $user): void {
            $this->withoutAudit(function () use ($user): void {
                $this->ensureCatalog();
                $user->assignRole(RoleName::SuperAdmin->value);
            });
        });
    }

    /**
     * A user with no roles and no permissions.
     */
    public function withoutRoles(): static
    {
        return $this->afterCreating(fn (PrivateUser $user) => $this->withoutAudit(fn () => $user->syncRoles([])));
    }

    public function withRole(RoleName $role): static
    {
        return $this->withoutRoles()->afterCreating(function (PrivateUser $user) use ($role): void {
            $this->withoutAudit(function () use ($user, $role): void {
                $this->ensureCatalog();
                $user->assignRole($role->value);
            });
        });
    }

    public function withPermissions(Permission ...$permissions): static
    {
        return $this->withoutRoles()->afterCreating(function (PrivateUser $user) use ($permissions): void {
            $this->withoutAudit(function () use ($user, $permissions): void {
                $this->ensureCatalog();
                $user->givePermissionTo(array_map(fn (Permission $permission): string => $permission->value, $permissions));
            });
        });
    }

    /**
     * Test setup is not staff activity; keep it out of the audit trail.
     */
    private function withoutAudit(callable $callback): void
    {
        activity()->withoutLogging($callback);
    }

    private function ensureCatalog(): void
    {
        if (! Role::where('name', RoleName::SuperAdmin->value)->exists()) {
            (new PermissionCatalogSynchronizer)->sync();
        }
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
