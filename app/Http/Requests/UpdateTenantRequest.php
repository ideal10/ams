<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only what Admin owns. The entity's legal name, tax identification and
     * contact details are edited by its staff in Office (`entity_settings`).
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string',
            'image_file' => 'nullable|file|mimes:png,jpg,jpeg',
            'signature_file' => 'nullable|file|mimes:png,jpg,jpeg',

            'domains' => 'array',

            // 'domain' => ['required', 'string', 'alpha_dash:ascii', 'unique:domains,domain'],
        ];
    }
}
