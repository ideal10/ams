<?php

namespace App\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateElectronicPaymentSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'string', 'exists:tenants,id'],
            'type' => ['required', 'string'],
            'is_active' => 'boolean',
            'test_mode' => 'boolean',
            'entity_code' => 'required|string',
            'api_key' => 'required|string',
            'service_code' => 'required|string',
        ];
    }
}
