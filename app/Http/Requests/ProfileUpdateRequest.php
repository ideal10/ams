<?php

namespace App\Http\Requests;

use App\Models\AdminUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Admin user's own profile: name, email, language and, only for whoever
 * may change it, the username.
 */
class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var AdminUser $user */
        $user = $this->user('admin');

        return [
            'name' => ['required', 'string', 'max:255'],
            // Left out for whoever may not change it, so a sent value is ignored.
            ...($user->canChangeOwnUsername() ? ['username' => AdminUser::usernameRules($user->id)] : []),
            'email' => AdminUser::emailRules($user->id),
            'locale' => ['sometimes', 'required', Rule::in(array_keys(config('app.admin_locales')))],
        ];
    }
}
