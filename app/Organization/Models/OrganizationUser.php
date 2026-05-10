<?php

namespace App\Organization\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * OrganizationUser
 *
 * @property string $id
 * @property string $name
 * @property string $username
 * @property string $password
 * @property \Illuminate\Support\Carbon|null $last_login_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OrganizationUser extends Authenticatable
{
    use HasUlids, HasApiTokens, HasFactory, Notifiable;

    protected $table = 'organization_users';

    protected $fillable = [
        'name',
        'username',
        'password'
    ];

    protected $hidden = [
        'password'
    ];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
