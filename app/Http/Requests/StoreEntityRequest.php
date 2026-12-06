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

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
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
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (filled($this->input('tenant_id'))) {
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
