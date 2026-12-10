<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import type { Entity } from '@/shared/types/models/Entity';
import type { EntityFormOptions } from '@/admin/types/EntityFormOptions';

type EntityFormData = Entity & { modules: string[] };

const { form, parents, levels, tenants, availableModules } = defineProps<{
    form: InertiaForm<EntityFormData>,
} & EntityFormOptions>();

if (!form.branding) {
    form.branding = { logo: null, primary_color: null, secondary_color: null };
}

function onTenantChange() {
    if (!form.tenant_id) {
        form.is_office_enabled = false;
        form.is_counter_enabled = false;
    }
}
</script>

<template>
    <form @submit.prevent>
        <div class="mb-5">
            <h3 class="mb-4">Información</h3>

            <div class="mb-3 row">
                <div class="col">
                    <label for="name" class="form-label">Nombre</label>
                    <input type="text" id="name" class="form-control" :class="{ 'is-invalid': form.errors.name }" required v-model="form.name">
                    <p class="invalid-feedback">{{ form.errors.name }}</p>
                </div>

                <div class="col">
                    <label for="slug" class="form-label">Slug</label>
                    <input type="text" id="slug" class="form-control" :class="{ 'is-invalid': form.errors.slug }" required v-model="form.slug">
                    <p class="invalid-feedback">{{ form.errors.slug }}</p>
                </div>

                <div class="col">
                    <label for="code" class="form-label">Código</label>
                    <input type="text" id="code" class="form-control" :class="{ 'is-invalid': form.errors.code }" v-model="form.code">
                    <p class="invalid-feedback">{{ form.errors.code }}</p>
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col">
                    <label for="parent_id" class="form-label">Entidad padre</label>
                    <select id="parent_id" class="form-select" :class="{ 'is-invalid': form.errors.parent_id }" v-model="form.parent_id">
                        <option :value="null">Ninguna</option>
                        <option v-for="parent in parents" :key="parent.id" :value="parent.id">{{ parent.name }}</option>
                    </select>
                    <p class="invalid-feedback">{{ form.errors.parent_id }}</p>
                </div>

                <div class="col">
                    <label for="entity_level_id" class="form-label">Nivel</label>
                    <select id="entity_level_id" class="form-select" :class="{ 'is-invalid': form.errors.entity_level_id }" v-model="form.entity_level_id">
                        <option :value="null">Sin nivel</option>
                        <option v-for="level in levels" :key="level.id" :value="level.id">{{ level.name }}</option>
                    </select>
                    <p class="invalid-feedback">{{ form.errors.entity_level_id }}</p>
                </div>

                <div class="col">
                    <label for="tenant_id" class="form-label">Tenant AMS</label>
                    <select id="tenant_id" class="form-select" :class="{ 'is-invalid': form.errors.tenant_id }" v-model="form.tenant_id" @change="onTenantChange">
                        <option :value="null">Sin tenant</option>
                        <option v-for="tenant in tenants" :key="tenant.id" :value="tenant.id">{{ tenant.name }}</option>
                    </select>
                    <p class="invalid-feedback">{{ form.errors.tenant_id }}</p>
                </div>
            </div>

            <div class="mb-3">
                <label for="subdomain" class="form-label">Subdominio</label>
                <input type="text" id="subdomain" class="form-control" :class="{ 'is-invalid': form.errors.subdomain }" v-model="form.subdomain">
                <p class="invalid-feedback">{{ form.errors.subdomain }}</p>
                <p class="form-text">
                    Un solo subdominio para Financiero y AMS. Con un tenant debe ser el del tenant (si se deja vacío, se
                    toma del tenant).
                </p>
            </div>

            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="is_active" v-model="form.is_active">
                <label class="form-check-label" for="is_active">Activa</label>
            </div>

            <div class="form-check form-switch mb-1">
                <input class="form-check-input" :class="{ 'is-invalid': form.errors.is_listed }" type="checkbox" role="switch" id="is_listed" v-model="form.is_listed">
                <label class="form-check-label" for="is_listed">Listada en el directorio público</label>
                <p class="invalid-feedback">{{ form.errors.is_listed }}</p>
            </div>
            <p class="form-text mb-3">El directorio de entidades del sitio muestra las entidades activas y listadas.</p>
        </div>

        <div class="mb-5">
            <h3 class="mb-4">Portales</h3>

            <p v-if="!form.tenant_id" class="form-text">Asigne un tenant para habilitar los portales.</p>

            <div class="form-check form-switch mb-2">
                <input class="form-check-input" :class="{ 'is-invalid': form.errors.is_office_enabled }" type="checkbox" role="switch" id="is_office_enabled" :disabled="!form.tenant_id" v-model="form.is_office_enabled">
                <label class="form-check-label" for="is_office_enabled">Office (funcionarios)</label>
                <p class="invalid-feedback">{{ form.errors.is_office_enabled }}</p>
            </div>

            <div class="form-check form-switch mb-2">
                <input class="form-check-input" :class="{ 'is-invalid': form.errors.is_counter_enabled }" type="checkbox" role="switch" id="is_counter_enabled" :disabled="!form.tenant_id" v-model="form.is_counter_enabled">
                <label class="form-check-label" for="is_counter_enabled">Counter (ciudadanos)</label>
                <p class="invalid-feedback">{{ form.errors.is_counter_enabled }}</p>
            </div>
        </div>

        <div class="mb-5">
            <h3 class="mb-4">Módulos de Office</h3>

            <div v-for="module in availableModules" :key="module.value" class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" :id="`module_${module.value}`" :value="module.value" v-model="form.modules">
                <label class="form-check-label" :for="`module_${module.value}`">{{ module.label }}</label>
            </div>
            <p class="text-danger small">{{ form.errors.modules }}</p>
        </div>

        <div v-if="form.branding" class="mb-5">
            <h3 class="mb-4">Marca</h3>

            <div class="mb-3 row">
                <div class="col">
                    <label for="branding_logo" class="form-label">URL del logo</label>
                    <input type="text" id="branding_logo" class="form-control" :class="{ 'is-invalid': form.errors['branding.logo'] }" v-model="form.branding.logo">
                    <p class="invalid-feedback">{{ form.errors['branding.logo'] }}</p>
                </div>

                <div class="col">
                    <label for="branding_primary_color" class="form-label">Color primario</label>
                    <input type="text" id="branding_primary_color" class="form-control" placeholder="#1a2b3c" :class="{ 'is-invalid': form.errors['branding.primary_color'] }" v-model="form.branding.primary_color">
                    <p class="invalid-feedback">{{ form.errors['branding.primary_color'] }}</p>
                </div>

                <div class="col">
                    <label for="branding_secondary_color" class="form-label">Color secundario</label>
                    <input type="text" id="branding_secondary_color" class="form-control" placeholder="#1a2b3c" :class="{ 'is-invalid': form.errors['branding.secondary_color'] }" v-model="form.branding.secondary_color">
                    <p class="invalid-feedback">{{ form.errors['branding.secondary_color'] }}</p>
                </div>
            </div>
        </div>
    </form>
</template>
