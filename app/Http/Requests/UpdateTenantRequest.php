<?php

namespace App\Http\Requests;

use App\Http\Controllers\TenantController;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Once the tenant has `tenant-settings` on, its business data and images
     * are edited in Office, so only the name and domains are accepted here.
     */
    public function rules(): array
    {
        /** @var Tenant $tenant */
        $tenant = $this->route('tenant');

        if (! TenantController::managesEntitySettings($tenant)) {
            return [
                'name' => 'required|string',
                'domains' => 'array',
            ];
        }

        return [
            'name' => 'required|string',
            'entity' => 'required|string',
            'department' => 'required|string',
            'identification_number' => 'required|string', // regex:/^\d{9}(-\d)?$/
            'slogan' => 'required|string',
            'image_file' => 'nullable|file|mimes:png,jpg,jpeg',
            'signature_file' => 'nullable|file|mimes:png,jpg,jpeg',
            'address' => 'required|string',
            'email' => 'required|email',
            'website' => 'required|url',
            'phone_number' => 'nullable|string',

            'domains' => 'array',

            // 'domain' => ['required', 'string', 'alpha_dash:ascii', 'unique:domains,domain'],
        ];
    }
}
