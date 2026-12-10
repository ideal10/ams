<?php

namespace App\Http\Requests;

use App\Enums\OfficeModule;
use App\Models\Entity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreEntityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The entity stands alone in the directory, without an AMS tenant. */
    public const TENANT_MODE_NONE = 'none';

    /** The entity is attached to a tenant that already exists. */
    public const TENANT_MODE_EXISTING = 'existing';

    /** A new tenant (database, domain) is created for the entity. */
    public const TENANT_MODE_NEW = 'new';

    /**
     * Whether this request creates a new tenant for the entity (creation wizard only).
     */
    public function createsTenant(): bool
    {
        return $this->entity() === null && $this->input('tenant_mode') === self::TENANT_MODE_NEW;
    }

    /**
     * The subdomain is normalised to lowercase. An entity with a tenant uses the
     * tenant's subdomain, so a blank one is taken from the tenant's first domain.
     */
    protected function prepareForValidation(): void
    {
        if ($this->entity() === null && in_array($this->input('tenant_mode'), [self::TENANT_MODE_NONE, self::TENANT_MODE_NEW], true)) {
            $this->merge(['tenant_id' => null]);
        }

        $subdomain = is_string($this->input('subdomain')) ? Str::lower(trim($this->input('subdomain'))) : $this->input('subdomain');
        $tenantId = $this->input('tenant_id');

        if (blank($subdomain) && is_string($tenantId) && $tenantId !== '') {
            $subdomain = Entity::tenantSubdomains($tenantId)[0] ?? null;
        }

        $this->merge(['subdomain' => blank($subdomain) ? null : $subdomain]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash:ascii', 'lowercase', Rule::unique('entities', 'slug')->ignore($this->entity())],
            'subdomain' => $this->baseSubdomainRules(),
            'code' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'string', Rule::exists('entities', 'id')],
            'entity_level_id' => ['nullable', 'integer', Rule::exists('entity_levels', 'id')],
            'tenant_id' => ['nullable', 'string', Rule::exists('tenants', 'id'), Rule::unique('entities', 'tenant_id')->ignore($this->entity())],
            'is_active' => ['boolean'],
            'is_listed' => ['boolean'],
            'is_office_enabled' => ['boolean'],
            'is_counter_enabled' => ['boolean'],
            'branding' => ['nullable', 'array:logo,primary_color,secondary_color'],
            'branding.logo' => ['nullable', 'string', 'max:2048'],
            'branding.primary_color' => ['nullable', 'hex_color'],
            'branding.secondary_color' => ['nullable', 'hex_color'],
            'modules' => ['array'],
            'modules.*' => [Rule::enum(OfficeModule::class)],
        ];

        if ($this->entity() !== null) {
            return $rules;
        }

        $rules['tenant_id'][] = 'required_if:tenant_mode,'.self::TENANT_MODE_EXISTING;

        return [...$rules, ...$this->newTenantRules()];
    }

    /**
     * Rules for the tenant the creation wizard can create alongside the entity.
     * The tenant takes the entity's name, and its domain is the entity's
     * subdomain. Business data (legal name, NIT, contact details) is entered by
     * the entity's staff in Office; the tenant pipeline seeds `entity_settings`.
     *
     * @return array<string, mixed>
     */
    private function newTenantRules(): array
    {
        return [
            'tenant_mode' => ['sometimes', Rule::in([self::TENANT_MODE_NONE, self::TENANT_MODE_EXISTING, self::TENANT_MODE_NEW])],
            'subdomain' => $this->input('tenant_mode') === self::TENANT_MODE_NEW
                ? [...$this->baseSubdomainRules(), 'required', Rule::unique('domains', 'domain')]
                : $this->baseSubdomainRules(),
        ];
    }

    /**
     * @return list<mixed>
     */
    private function baseSubdomainRules(): array
    {
        return ['nullable', 'string', 'max:63', 'regex:'.Entity::SUBDOMAIN_PATTERN, Rule::unique('entities', 'subdomain')->ignore($this->entity())];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'subdomain' => 'subdominio',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subdomain.regex' => 'El subdominio solo admite minúsculas, números y guiones internos.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (filled($this->input('tenant_id')) || $this->createsTenant()) {
                    return;
                }

                foreach (['is_office_enabled', 'is_counter_enabled'] as $portal) {
                    if ($this->boolean($portal)) {
                        $validator->errors()->add($portal, 'Un portal solo puede habilitarse si la entidad tiene un tenant.');
                    }
                }
            },
            function (Validator $validator): void {
                $tenantId = $this->input('tenant_id');

                if (! is_string($tenantId) || $tenantId === '' || $validator->errors()->hasAny(['tenant_id', 'subdomain'])) {
                    return;
                }

                // A tenant without a usable domain leaves the entity without a subdomain.
                $tenantSubdomains = Entity::tenantSubdomains($tenantId);
                $subdomain = $this->input('subdomain');

                if ($tenantSubdomains === [] && $subdomain !== null) {
                    $validator->errors()->add('subdomain', 'El tenant no tiene un dominio que coincida con este subdominio.');
                } elseif ($tenantSubdomains !== [] && ! in_array($subdomain, $tenantSubdomains, true)) {
                    $validator->errors()->add('subdomain', 'Con un tenant, el subdominio debe ser el del tenant: '.implode(', ', $tenantSubdomains).'.');
                }
            },
            function (Validator $validator): void {
                $entity = $this->entity();

                if ($entity !== null && $entity->wouldCreateCycleWith($this->input('parent_id'))) {
                    $validator->errors()->add('parent_id', 'La entidad padre no puede ser la misma entidad ni una de sus dependencias.');
                }
            },
        ];
    }

    /**
     * The entity being edited, or null when creating one.
     */
    protected function entity(): ?Entity
    {
        $entity = $this->route('entity');

        return $entity instanceof Entity ? $entity : null;
    }
}
