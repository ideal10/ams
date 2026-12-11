<?php

namespace Database\Factories;

use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Contracts\Role;
use Spatie\Permission\PermissionRegistrar;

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
     * Full access to the Admin (before roles, every admin user had it).
     */
    public function superAdmin(): static
    {
        return $this->withRole(AdminRoleName::SuperAdmin->value);
    }

    /**
     * An account with this Admin role, created when missing.
     */
    public function withRole(string $roleName): static
    {
        return $this->afterCreating(function (AdminUser $user) use ($roleName): void {
            $user->assignRole(self::roleClass()::findOrCreate($roleName, AdminRoleName::GUARD));
        });
    }

    /**
     * An account whose (new) role grants only these permissions ("services.view", ...).
     */
    public function withPermissions(string ...$permissions): static
    {
        return $this->afterCreating(function (AdminUser $user) use ($permissions): void {
            $permissionClass = app(PermissionRegistrar::class)->getPermissionClass();
            $role = self::roleClass()::create(['name' => 'Rol '.Str::random(8), 'guard_name' => AdminRoleName::GUARD]);

            foreach ($permissions as $permission) {
                $permissionClass::findOrCreate($permission, AdminRoleName::GUARD);
            }

            $role->syncPermissions($permissions);
            $user->assignRole($role);
        });
    }

    /**
     * @return class-string<Role&Model>
     */
    private static function roleClass(): string
    {
        return app(PermissionRegistrar::class)->getRoleClass();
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
