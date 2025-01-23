<?php

namespace App\Http\Requests;

use App\Http\Middleware\CentralAuth;
use Illuminate\Foundation\Http\FormRequest;

class StoreTenantRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return CentralAuth::check($this);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'domain' => ['required', 'string', 'unique:domains,domain', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'tenancy_db_name' => ['nullable', 'string', 'regex:/^[a-z0-9]+(?:_[a-z0-9]+)*$/'],
            'tenancy_db_username' => ['present_with:tenancy_db_name', 'string'],
            'tenancy_db_password' => ['present_with:tenancy_db_name', 'string'],
            'tenancy_db_host' => ['nullable', 'string', 'regex:/^(((25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])\.){3}(25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])|(([0-9a-fA-F]{1,4}:){7}[0-9a-fA-F]{1,4}|(([0-9a-fA-F]{1,4}:){1,7}:|::([0-9a-fA-F]{1,4}:){1,6}|([0-9a-fA-F]{1,4}:){1,6}:[0-9a-fA-F]{1,4})))$/'],
            'tenancy_db_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'nombre' => ['required', 'string'],
            'departamento' => ['required', 'string'],
            'nit' => ['required', 'string', 'regex:/^\d{9}(-\d)?$/'],
            'lema' => ['required', 'string'],
            'direccion' => ['required', 'string'],
            'entidad' => ['required', 'string'],
            'correo' => ['required', 'email'],
            'pagina' => ['required', 'url'],
            'telefono' => ['nullable', 'string'],
            'pasarela_pago' => ['required', 'string'],
            'wompi_public_key' => ['nullable', 'string'],
            'wompi_private_key' => ['nullable', 'string'],
            'wompi_events_secret' => ['nullable', 'string'],
            'wompi_integrity_secret' => ['nullable', 'string'],
            'wompi_public_key_local' => ['nullable', 'string'],
            'wompi_private_key_local' => ['nullable', 'string'],
            'wompi_events_secret_local' => ['nullable', 'string'],
            'wompi_integrity_secret_local' => ['nullable', 'string'],
            'ecollect_api_key' => ['nullable', 'string'],
            'ecollect_entity_code' => ['nullable', 'string'],
            'ecollect_service_code' => ['nullable', 'string'],
            'nuvei_api_key' => ['nullable', 'string'],
            'nuvei_api_login' => ['nullable', 'string'],
            'imagen' => ['nullable', 'file', 'image'],
        ];
    }
}
