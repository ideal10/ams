<?php

namespace App\Http\Requests;

use App\Enums\OfficeModule;
use App\Models\Entity;
use Illuminate\Foundation\Http\FormRequest;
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

    protected function prepareForValidation(): void
    {
        if ($this->entity() === null && in_array($this->input('tenant_mode'), [self::TENANT_MODE_NONE, self::TENANT_MODE_NEW], true)) {
            $this->merge(['tenant_id' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash:ascii', 'lowercase', Rule::unique('entities', 'slug')->ignore($this->entity())],
            'code' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'string', Rule::exists('entities', 'id')],
            'entity_level_id' => ['nullable', 'integer', Rule::exists('entity_levels', 'id')],
            'tenant_id' => ['nullable', 'string', Rule::exists('tenants', 'id'), Rule::unique('entities', 'tenant_id')->ignore($this->entity())],
            'is_active' => ['boolean'],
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
     * They mirror StoreTenantRequest; the tenant takes the entity's name.
     *
     * @return array<string, mixed>
     */
    private function newTenantRules(): array
    {
        $onlyForNewTenant = 'exclude_unless:tenant_mode,'.self::TENANT_MODE_NEW;

        return [
            'tenant_mode' => ['sometimes', Rule::in([self::TENANT_MODE_NONE, self::TENANT_MODE_EXISTING, self::TENANT_MODE_NEW])],
            'new_tenant' => [$onlyForNewTenant, 'required', 'array'],
            'new_tenant.domain' => [$onlyForNewTenant, 'required', 'string', 'max:63', 'alpha_dash:ascii', 'lowercase', Rule::unique('domains', 'domain')],
            'new_tenant.entity' => [$onlyForNewTenant, 'required', 'string', 'max:255'],
            'new_tenant.department' => [$onlyForNewTenant, 'required', 'string', 'max:255'],
            'new_tenant.identification_number' => [$onlyForNewTenant, 'required', 'string', 'max:255'],
            'new_tenant.slogan' => [$onlyForNewTenant, 'required', 'string', 'max:255'],
            'new_tenant.address' => [$onlyForNewTenant, 'required', 'string', 'max:255'],
            'new_tenant.email' => [$onlyForNewTenant, 'required', 'email', 'max:255'],
            'new_tenant.website' => [$onlyForNewTenant, 'required', 'url', 'max:255'],
            'new_tenant.phone_number' => [$onlyForNewTenant, 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'new_tenant.domain' => 'subdominio',
            'new_tenant.entity' => 'tipo de entidad',
            'new_tenant.department' => 'departamento',
            'new_tenant.identification_number' => 'NIT',
            'new_tenant.slogan' => 'lema',
            'new_tenant.address' => 'dirección',
            'new_tenant.email' => 'correo',
            'new_tenant.website' => 'sitio web',
            'new_tenant.phone_number' => 'teléfono',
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
