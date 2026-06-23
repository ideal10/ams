<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import type { ElectronicPaymentSetting } from '@/shared/types/models/ElectronicPaymentSetting';

defineProps<{
    form: InertiaForm<ElectronicPaymentSetting>;
    tenants: { id: string; name: string }[];
}>();

const availableTypes = ['ecollect'];
</script>

<template>
    <form @submit.prevent>
        <div class="mb-5">
            <h3 class="mb-4">Service</h3>

            <div class="mb-3 row">
                <div class="col-md-4">
                    <label for="tenant_id" class="form-label">Tenant</label>
                    <select id="tenant_id" class="form-select" :class="{ 'is-invalid': form.errors.tenant_id }" v-model="form.tenant_id" required>
                        <option value="" disabled>Select a tenant</option>
                        <option v-for="t in tenants" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                    <p class="invalid-feedback">{{ form.errors.tenant_id }}</p>
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col-md-4">
                    <label for="type" class="form-label">Type</label>
                    <select id="type" class="form-select" :class="{ 'is-invalid': form.errors.type }" v-model="form.type" required>
                        <option value="" disabled>Select a type</option>
                        <option v-for="t in availableTypes" :key="t" :value="t">{{ t }}</option>
                    </select>
                    <p class="invalid-feedback">{{ form.errors.type }}</p>
                </div>

                <div class="col-md-4 d-flex align-items-end gap-3">
                    <div class="form-check mb-2">
                        <input type="checkbox" id="is_active" class="form-check-input" v-model="form.is_active">
                        <label for="is_active" class="form-check-label">Active</label>
                    </div>
                    <div class="form-check mb-2">
                        <input type="checkbox" id="test_mode" class="form-check-input" v-model="form.test_mode">
                        <label for="test_mode" class="form-check-label">Test Mode</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="mb-5">
            <h3 class="mb-4">Credentials</h3>

            <div class="mb-3 row">
                <div class="col-md-6">
                    <label for="entity_code" class="form-label">Entity Code</label>
                    <input type="text" id="entity_code" class="form-control" :class="{ 'is-invalid': form.errors.entity_code }" v-model="form.entity_code" required>
                    <p class="invalid-feedback">{{ form.errors.entity_code }}</p>
                </div>

                <div class="col-md-6">
                    <label for="service_code" class="form-label">Service Code</label>
                    <input type="text" id="service_code" class="form-control" :class="{ 'is-invalid': form.errors.service_code }" v-model="form.service_code" required>
                    <p class="invalid-feedback">{{ form.errors.service_code }}</p>
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col-md-6">
                    <label for="api_key" class="form-label">API Key</label>
                    <input type="password" id="api_key" class="form-control" :class="{ 'is-invalid': form.errors.api_key }" v-model="form.api_key" required autocomplete="new-password">
                    <p class="invalid-feedback">{{ form.errors.api_key }}</p>
                </div>
            </div>
        </div>
    </form>
</template>
