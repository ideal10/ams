<?php

namespace App\Admin\Http\Requests;

use App\Http\Middleware\CentralAuth;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string',
            'entity' => 'required|string',
            'department' => 'required|string',
            'identification_number' => 'required|string', // regex:/^\d{9}(-\d)?$/
            'slogan' => 'required|string',
            'image_file' => 'nullable|file|image',
            'address' => 'required|string',
            'email' => 'required|email',
            'website' => 'required|url',
            'phone_number' => 'nullable|string',

            'domains' => 'array',

            //'domain' => ['required', 'string', 'alpha_dash:ascii', 'unique:domains,domain'],
            'legacy_database_credentials' => ['nullable', 'array:database,username,password,host'],
            'legacy_database_credentials.database' => ['nullable', 'string', 'alpha_dash:ascii'],
            'legacy_database_credentials.username' => ['nullable', 'string'],
            'legacy_database_credentials.password' => ['nullable', 'string'],
            'legacy_database_credentials.host' => ['nullable', 'string'],
        ];
    }
}
