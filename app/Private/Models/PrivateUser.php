<?php

namespace App\Private\Models;

use App\Enums\IdType;
use App\Models\Concerns\AuditsChanges;
use App\Private\Enums\Authorization\Permission;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * PrivateUser
 *
 * @property string $id
 * @property string $name
 * @property string $username
 * @property IdType|null $identification_type
 * @property string|null $identification_number
 * @property string|null $email
 * @property string|null $password
 * @property CarbonInterface|null $last_login_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PrivateUser extends Authenticatable
{
    use AuditsChanges, HasApiTokens, HasFactory, HasRoles, HasUlids, Notifiable;

    protected string $guard_name = 'private';

    protected $table = 'private_users';

    protected $fillable = [
        'name',
        'username',
        'identification_type',
        'identification_number',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'identification_type' => IdType::class,
        ];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['last_login_at', 'email_verified_at'];
    }

    /**
     * Every catalog permission the user holds, through roles, direct grants
     * or `Gate::before` (super admins hold them all).
     *
     * @return list<string>
     */
    public function catalogPermissions(): array
    {
        return array_values(array_filter(Permission::values(), fn (string $permission): bool => $this->can($permission)));
    }
}
