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

    /** Logo uploads: the entity's own image, shown in the directories. */
    public const LOGO_RULES = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'];

    /**
     * Whether this request creates a new tenant for the entity: in the creation
     * wizard, or from the edit form of an entity that has no tenant yet.
     */
    public function createsTenant(): bool
    {
        return $this->choosesTenant() && $this->input('tenant_mode') === self::TENANT_MODE_NEW;
    }

    /**
     * Whether the tenant may still be chosen (none, existing or new): always
     * when creating, and while the edited entity has no tenant. A tenant, once
     * attached, stays (there is no "detach AMS").
     */
    private function choosesTenant(): bool
    {
        return $this->entity()?->tenant_id === null;
    }

    /**
     * The subdomain is normalised to lowercase. An entity with a tenant uses the
     * tenant's subdomain, so a blank one is taken from the tenant's first domain.
     */
    protected function prepareForValidation(): void
    {
        if ($this->choosesTenant() && in_array($this->input('tenant_mode'), [self::TENANT_MODE_NONE, self::TENANT_MODE_NEW], true)) {
            $this->merge(['tenant_id' => null]);
        }

        // Product links may be typed without a scheme ("cubarral.gov.co").
        $links = $this->input('links');

        if (is_array($links)) {
            foreach ($links as $key => $row) {
                if (is_array($row) && is_string($row['href'] ?? null)) {
                    $links[$key]['href'] = self::normalizeUrl($row['href']);
                }
            }

            $this->merge(['links' => $links]);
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
            'logo' => self::LOGO_RULES,
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')],
            'remove_logo' => ['nullable', 'boolean'],
            'links' => ['array'],
            'links.*.id' => ['nullable', 'integer'],
            'links.*.name' => ['required', 'string', 'max:255'],
            'links.*.href' => ['required', 'url', 'max:255'],
            'links.*.client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')],
            // Null (multipart cannot send an empty list) means no module.
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::enum(OfficeModule::class)],
        ];

        if (! $this->choosesTenant()) {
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
     * Add https:// to a link typed without a scheme.
     */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            return $url;
        }

        return 'https://'.ltrim($url, '/');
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
            'logo' => __('logo'),
            'links.*.name' => __('nombre del enlace'),
            'links.*.href' => __('dirección del enlace'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subdomain.regex' => 'El subdominio solo admite minúsculas, números y guiones internos.',
            'logo.mimes' => __('El logo debe ser una imagen JPG, PNG o WEBP.'),
            'logo.max' => __('El logo no puede pesar más de 2 MB.'),
            'links.*.href.url' => __('El enlace no es válido. Escribe una dirección como cubarral.gov.co'),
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

                if ($entity?->tenant_id !== null && $this->input('tenant_id') !== $entity->tenant_id) {
                    $validator->errors()->add('tenant_id', 'El tenant de la entidad no se puede cambiar ni quitar.');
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
