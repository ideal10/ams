<?php

namespace App\Http\Requests;

use App\Http\Controllers\UserController;
use App\Models\AdminUser;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => AdminUser::usernameRules($this->route('user')?->id),
            'role' => [
                'required', 'string',
                Rule::exists('roles', 'name')->where('guard_name', 'admin'),
                // Only a Super admin makes Super admins; others only give roles within their own permissions.
                function (string $attribute, mixed $value, Closure $fail): void {
                    $role = UserController::adminRoles()->with('permissions')->firstWhere('name', $value);

                    if ($role && ! UserController::canAssign($this->user(), $role)) {
                        $fail(__('No puedes asignar un rol con permisos que tú no tienes.'));
                    }
                },
            ],
            'email' => AdminUser::emailRules($this->route('user')?->id),
        ];
    }
}
