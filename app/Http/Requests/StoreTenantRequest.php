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
            'financiero_db' => ['required', 'array:database,username,password'],
            'financiero_db.database' => ['required', 'string', 'regex:/^[a-z0-9]+(?:_[a-z0-9]+)*$/'],
            'financiero_db.username' => ['required', 'string'],
            'financiero_db.password' => ['required', 'string'],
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
