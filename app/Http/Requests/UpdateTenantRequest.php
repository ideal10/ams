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
     * contact details are edited by its staff in Office (`entity_settings`),
     * and so are the PDF letterhead logo and signature images.
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string',

            'domains' => 'array',

            // 'domain' => ['required', 'string', 'alpha_dash:ascii', 'unique:domains,domain'],
        ];
    }
}
