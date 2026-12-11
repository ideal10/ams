<?php

namespace App\Models;

use App\Enums\AdminRoleName;
use App\Models\Concerns\AuditsChanges;
use App\Notifications\AdminResetPassword;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Admin User
 *
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string|null $email
 * @property string $password
 * @property bool $must_change_password
 * @property string $locale
 * @property CarbonInterface|null $last_login_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AdminUser extends Authenticatable
{
    use AuditsChanges, HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $table = 'admin_users';

    /** Roles and permissions of the Admin live on their own guard. */
    protected string $guard_name = AdminRoleName::GUARD;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'must_change_password',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Same defaults as the columns, so a new instance has them before it is
     * read back (the panel's language, no temporary password).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => 'es',
        'must_change_password' => false,
    ];

    /** Can do everything, and manages users and roles without limits. */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(AdminRoleName::SuperAdmin->value, AdminRoleName::GUARD);
    }

    /**
     * The username is the account's identity (signing in, recovering the
     * password), so nobody changes their own: someone who may edit users does
     * it from the users page. A Super admin may, as nobody is above them.
     */
    public function canChangeOwnUsername(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * "¿Olvidaste tu contraseña?": the branded mail, to the account's email.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new AdminResetPassword($token));
    }

    /** The one role a user has (the Admin assigns exactly one). */
    public function roleName(): ?string
    {
        return $this->roles->first()?->name;
    }

    /**
     * Validation rules for the username, the account's sign-in identity. No
     * "@" allowed, so a sign-in form can tell a username from an email.
     *
     * @return list<string|Unique>
     */
    public static function usernameRules(?int $ignoreId = null): array
    {
        return [
            'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/i',
            Rule::unique('admin_users', 'username')->ignore($ignoreId),
        ];
    }

    /**
     * Validation rules for the optional email, used for password recovery
     * and notification mail only.
     *
     * @return list<string|Unique>
     */
    public static function emailRules(?int $ignoreId = null): array
    {
        return [
            'nullable', 'string', 'email', 'max:255',
            Rule::unique('admin_users', 'email')->ignore($ignoreId),
        ];
    }

    /**
     * Stored lowercase and trimmed so signing in is case-insensitive.
     *
     * @return Attribute<never, string|null>
     */
    protected function username(): Attribute
    {
        return Attribute::set(
            fn (?string $value): ?string => filled($value) ? mb_strtolower(trim($value)) : null,
        );
    }

    /**
     * Stored lowercase and trimmed; empty means "no email".
     *
     * @return Attribute<never, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::set(
            fn (?string $value): ?string => filled($value) ? mb_strtolower(trim($value)) : null,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return ['last_login_at'];
    }
}
