<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Admin User
 *
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string $password
 * @property string $locale
 * @property CarbonInterface|null $last_login_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AdminUser extends Authenticatable
{
    use AuditsChanges, HasApiTokens, HasFactory, Notifiable;

    protected $table = 'admin_users';

    protected $fillable = [
        'name',
        'username',
        'password',
        'locale',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['last_login_at'];
    }
}
