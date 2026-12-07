<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import type { ElectronicPaymentSetting } from '@/shared/types/models/ElectronicPaymentSetting';

defineProps<{
    form: InertiaForm<ElectronicPaymentSetting>;
    /** Tenants to choose from when creating; an existing setting stays with its tenant. */
    tenants?: { id: string; name: string }[];
    tenantName?: string;
}>();

const availableTypes = ['ecollect', 'wompi'];
</script>

<template>
    <form @submit.prevent>
        <div class="mb-5">
            <h3 class="mb-4">Service</h3>

            <div class="mb-3 row">
                <div class="col-md-4">
                    <label for="tenant_id" class="form-label">Tenant</label>
                    <input v-if="!tenants" type="text" id="tenant_id" class="form-control" :value="tenantName" disabled>
                    <select v-else id="tenant_id" class="form-select" :class="{ 'is-invalid': form.errors.tenant_id }" v-model="form.tenant_id" required>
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

        <div class="mb-5" v-if="form.type === 'ecollect'">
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
                    <label for="property_tax_service_code" class="form-label">Property Tax ERP Agent Service Code (optional)</label>
                    <input type="text" id="property_tax_service_code" class="form-control" :class="{ 'is-invalid': form.errors.property_tax_service_code }" v-model="form.property_tax_service_code" maxlength="2" placeholder="01">
                    <p class="invalid-feedback">{{ form.errors.property_tax_service_code }}</p>
                    <div class="form-text">Two digits. Blank uses eCollect's <code>01</code>. Also printed in the invoice barcode (<code>8020</code>).</div>
                </div>

                <div class="col-md-6">
                    <label for="ica_service_code" class="form-label">ICA ERP Agent Service Code (optional)</label>
                    <input type="text" id="ica_service_code" class="form-control" :class="{ 'is-invalid': form.errors.ica_service_code }" v-model="form.ica_service_code" placeholder="02">
                    <p class="invalid-feedback">{{ form.errors.ica_service_code }}</p>
                    <div class="form-text">Blank uses eCollect's <code>02</code> for Industry and Commerce tax.</div>
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col-md-6">
                    <label for="agreement_installment_service_code" class="form-label">Agreement Installment ERP Agent Service Code (optional)</label>
                    <input type="text" id="agreement_installment_service_code" class="form-control" :class="{ 'is-invalid': form.errors.agreement_installment_service_code }" v-model="form.agreement_installment_service_code" maxlength="2" placeholder="04">
                    <p class="invalid-feedback">{{ form.errors.agreement_installment_service_code }}</p>
                    <div class="form-text">Two digits. Blank uses <code>04</code>, the code printed in Financiero's agreement installment invoice barcode (<code>8020</code>).</div>
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col-md-6">
                    <label for="other_collections_service_code" class="form-label">Other Collections ERP Agent Service Code (optional)</label>
                    <input type="text" id="other_collections_service_code" class="form-control" :class="{ 'is-invalid': form.errors.other_collections_service_code }" v-model="form.other_collections_service_code" maxlength="2" placeholder="03">
                    <p class="invalid-feedback">{{ form.errors.other_collections_service_code }}</p>
                    <div class="form-text">Two digits. Blank uses <code>03</code>, the code printed in Financiero's other collections (<em>otros recaudos</em>) invoice barcode (<code>8020</code>).</div>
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

        <div class="mb-5" v-else-if="form.type === 'wompi'">
            <h3 class="mb-4">Credentials</h3>

            <div class="mb-3 row">
                <div class="col-md-6">
                    <label for="public_key" class="form-label">Public Key</label>
                    <input type="text" id="public_key" class="form-control" :class="{ 'is-invalid': form.errors.public_key }" v-model="form.public_key" required>
                    <p class="invalid-feedback">{{ form.errors.public_key }}</p>
                </div>

                <div class="col-md-6">
                    <label for="private_key" class="form-label">Private Key</label>
                    <input type="password" id="private_key" class="form-control" :class="{ 'is-invalid': form.errors.private_key }" v-model="form.private_key" required autocomplete="new-password">
                    <p class="invalid-feedback">{{ form.errors.private_key }}</p>
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col-md-6">
                    <label for="integrity_secret" class="form-label">Integrity Secret</label>
                    <input type="password" id="integrity_secret" class="form-control" :class="{ 'is-invalid': form.errors.integrity_secret }" v-model="form.integrity_secret" required autocomplete="new-password">
                    <p class="invalid-feedback">{{ form.errors.integrity_secret }}</p>
                </div>

                <div class="col-md-6">
                    <label for="events_secret" class="form-label">Events Secret</label>
                    <input type="password" id="events_secret" class="form-control" :class="{ 'is-invalid': form.errors.events_secret }" v-model="form.events_secret" required autocomplete="new-password">
                    <p class="invalid-feedback">{{ form.errors.events_secret }}</p>
                </div>
            </div>
        </div>
    </form>
</template>
