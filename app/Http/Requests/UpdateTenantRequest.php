<?php

namespace App\Http\Requests;

use App\Http\Controllers\TenantController;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateTenantRequest extends FormRequest
{
    /** A bare DNS label ("cubarral") or a full host ("cubarral.webams.co"). */
    private const DOMAIN_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Domains are trimmed and lowercased before they are checked.
     */
    protected function prepareForValidation(): void
    {
        $domains = $this->input('domains');

        if (is_array($domains)) {
            $this->merge(['domains' => array_map(
                fn (mixed $row): mixed => is_array($row) && is_string($row['domain'] ?? null) ? ['domain' => Str::lower(trim($row['domain']))] : $row,
                $domains,
            )]);
        }
    }

    /**
     * The name and the domains. While the tenant has `tenant-settings` off,
     * also its business data and PDF logo and signature, as main's tenant
     * form had them; once it is on, the entity's staff edit those in Office
     * (`entity_settings`) and they are not accepted here.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Tenant|null $tenant */
        $tenant = $this->route('tenant');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'domains' => ['required', 'array', 'min:1'],
            'domains.*.domain' => [
                'required', 'string', 'max:255', 'distinct', 'regex:'.self::DOMAIN_PATTERN,
                Rule::unique('domains', 'domain')->where(fn ($query) => $query->where('tenant_id', '!=', $tenant?->getKey())),
            ],
        ];

        if ($tenant instanceof Tenant && TenantController::managesEntitySettings($tenant)) {
            $rules += [
                'entity' => ['sometimes', 'required', 'string'],
                'department' => ['sometimes', 'required', 'string'],
                'identification_number' => ['sometimes', 'required', 'string'],
                'slogan' => ['sometimes', 'required', 'string'],
                'address' => ['sometimes', 'required', 'string'],
                'email' => ['sometimes', 'required', 'email'],
                'website' => ['sometimes', 'required', 'url'],
                'phone_number' => ['sometimes', 'nullable', 'string'],
                'image_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg'],
                'signature_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg'],
            ];
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    public function domainNames(): array
    {
        return array_values(array_map(fn (array $row): string => $row['domain'], $this->validated('domains')));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'domains' => 'dominios',
            'domains.*.domain' => 'dominio',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'domains.required' => 'El tenant necesita al menos un dominio.',
            'domains.*.domain.regex' => 'El dominio solo admite minúsculas, números, guiones internos y puntos.',
            'domains.*.domain.unique' => 'Ese dominio ya es de otro tenant.',
        ];
    }
}
