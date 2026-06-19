<?php

namespace App\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'type' => [
                'required',
                'string',
                Rule::unique('electronic_payment_settings', 'type')
                    ->whereNull('deleted_at')
                    ->ignore($this->route('electronic_payment_setting')),
            ],
            'test_mode' => 'boolean',
            'entity_code' => 'required|string',
            'api_key' => 'required|string',
            'service_code' => 'required|string',
        ];
    }
}
