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
            'type' => ['required', 'string', 'in:ecollect,wompi'],
            'is_active' => 'boolean',
            'test_mode' => 'boolean',
            'entity_code' => ['required_if:type,ecollect', 'string'],
            'api_key' => ['required_if:type,ecollect', 'string'],
            'service_code' => ['required_if:type,ecollect', 'string'],
            'property_tax_service_code' => ['nullable', 'string', 'digits:2'],
            'ica_service_code' => ['nullable', 'string'],
            'agreement_installment_service_code' => ['nullable', 'string', 'digits:2'],
            'other_collections_service_code' => ['nullable', 'string', 'digits:2'],
            'public_key' => ['required_if:type,wompi', 'string'],
            'private_key' => ['required_if:type,wompi', 'string'],
            'integrity_secret' => ['required_if:type,wompi', 'string'],
            'events_secret' => ['required_if:type,wompi', 'string'],
        ];
    }
}
