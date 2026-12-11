<script setup lang="ts">
/**
 * The fields of an electronic payment setting: the tenant, the gateway and its
 * credentials (eCollect or Wompi). Secrets are password inputs.
 */
import type { InertiaForm } from '@inertiajs/vue3';
import InputError from '@/admin/components/form/InputError.vue';

export interface PaymentSettingFormData {
    tenant_id: string;
    type: string;
    is_active: boolean;
    test_mode: boolean;
    entity_code: string;
    api_key: string;
    service_code: string;
    property_tax_service_code: string;
    ica_service_code: string;
    agreement_installment_service_code: string;
    other_collections_service_code: string;
    public_key: string;
    private_key: string;
    integrity_secret: string;
    events_secret: string;
}

defineProps<{
    form: InertiaForm<PaymentSettingFormData>;
    /** Tenants to choose from; without them the tenant is shown read-only. */
    tenants?: { id: string; name: string }[];
    tenantName?: string;
}>();

const availableTypes = [
    { value: 'ecollect', label: 'eCollect' },
    { value: 'wompi', label: 'Wompi' },
];
const checkbox = 'h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500';
const code = 'rounded bg-slate-100 px-1';
</script>

<template>
    <div class="space-y-6">
        <section class="space-y-4">
            <h2 class="font-bold text-slate-900">{{ __('Servicio') }}</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="tenant_id" class="field-label">{{ __('Tenant') }}</label>
                    <input v-if="!tenants" id="tenant_id" type="text" class="field-input" :value="tenantName" disabled>
                    <select v-else id="tenant_id" v-model="form.tenant_id" class="field-input" required>
                        <option value="" disabled>{{ __('Seleccione un tenant') }}</option>
                        <option v-for="tenant in tenants" :key="tenant.id" :value="tenant.id">{{ tenant.name }}</option>
                    </select>
                    <InputError :message="form.errors.tenant_id" class="mt-2" />
                </div>

                <div>
                    <label for="type" class="field-label">{{ __('Pasarela') }}</label>
                    <select id="type" v-model="form.type" class="field-input" required>
                        <option value="" disabled>{{ __('Seleccione una pasarela') }}</option>
                        <option v-for="type in availableTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                    </select>
                    <InputError :message="form.errors.type" class="mt-2" />
                </div>
            </div>

            <div class="flex flex-wrap gap-6">
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input id="is_active" v-model="form.is_active" type="checkbox" :class="checkbox">
                    {{ __('Activa') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input id="test_mode" v-model="form.test_mode" type="checkbox" :class="checkbox">
                    {{ __('Modo de pruebas') }}
                </label>
            </div>
        </section>

        <section v-if="form.type === 'ecollect'" class="space-y-4 border-t border-slate-100 pt-6">
            <h2 class="font-bold text-slate-900">{{ __('Credenciales de eCollect') }}</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="entity_code" class="field-label">{{ __('Código de entidad') }}</label>
                    <input id="entity_code" v-model="form.entity_code" type="text" class="field-input" required>
                    <InputError :message="form.errors.entity_code" class="mt-2" />
                </div>
                <div>
                    <label for="service_code" class="field-label">{{ __('Código de servicio') }}</label>
                    <input id="service_code" v-model="form.service_code" type="text" class="field-input" required>
                    <InputError :message="form.errors.service_code" class="mt-2" />
                </div>

                <div>
                    <label for="property_tax_service_code" class="field-label">{{ __('Código de servicio ERP de predial (opcional)') }}</label>
                    <input id="property_tax_service_code" v-model="form.property_tax_service_code" type="text" class="field-input" maxlength="2" placeholder="01">
                    <p class="mt-1 text-xs text-slate-500">Dos dígitos. Vacío usa <code :class="code">01</code> de eCollect. También se imprime en el código de barras de la factura (<code :class="code">8020</code>).</p>
                    <InputError :message="form.errors.property_tax_service_code" class="mt-2" />
                </div>
                <div>
                    <label for="ica_service_code" class="field-label">{{ __('Código de servicio ERP de ICA (opcional)') }}</label>
                    <input id="ica_service_code" v-model="form.ica_service_code" type="text" class="field-input" placeholder="02">
                    <p class="mt-1 text-xs text-slate-500">Vacío usa <code :class="code">02</code> de eCollect para el impuesto de industria y comercio.</p>
                    <InputError :message="form.errors.ica_service_code" class="mt-2" />
                </div>

                <div>
                    <label for="agreement_installment_service_code" class="field-label">{{ __('Código de servicio ERP de cuotas de acuerdos (opcional)') }}</label>
                    <input id="agreement_installment_service_code" v-model="form.agreement_installment_service_code" type="text" class="field-input" maxlength="2" placeholder="04">
                    <p class="mt-1 text-xs text-slate-500">Dos dígitos. Vacío usa <code :class="code">04</code>, el código del código de barras (<code :class="code">8020</code>) de las facturas de cuotas de acuerdos de Financiero.</p>
                    <InputError :message="form.errors.agreement_installment_service_code" class="mt-2" />
                </div>
                <div>
                    <label for="other_collections_service_code" class="field-label">{{ __('Código de servicio ERP de otros recaudos (opcional)') }}</label>
                    <input id="other_collections_service_code" v-model="form.other_collections_service_code" type="text" class="field-input" maxlength="2" placeholder="03">
                    <p class="mt-1 text-xs text-slate-500">Dos dígitos. Vacío usa <code :class="code">03</code>, el código del código de barras (<code :class="code">8020</code>) de las facturas de otros recaudos de Financiero.</p>
                    <InputError :message="form.errors.other_collections_service_code" class="mt-2" />
                </div>

                <div>
                    <label for="api_key" class="field-label">{{ __('API key') }}</label>
                    <input id="api_key" v-model="form.api_key" type="password" class="field-input" required autocomplete="new-password">
                    <InputError :message="form.errors.api_key" class="mt-2" />
                </div>
            </div>
        </section>

        <section v-else-if="form.type === 'wompi'" class="space-y-4 border-t border-slate-100 pt-6">
            <h2 class="font-bold text-slate-900">{{ __('Credenciales de Wompi') }}</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="public_key" class="field-label">{{ __('Llave pública') }}</label>
                    <input id="public_key" v-model="form.public_key" type="text" class="field-input" required>
                    <InputError :message="form.errors.public_key" class="mt-2" />
                </div>
                <div>
                    <label for="private_key" class="field-label">{{ __('Llave privada') }}</label>
                    <input id="private_key" v-model="form.private_key" type="password" class="field-input" required autocomplete="new-password">
                    <InputError :message="form.errors.private_key" class="mt-2" />
                </div>
                <div>
                    <label for="integrity_secret" class="field-label">{{ __('Secreto de integridad') }}</label>
                    <input id="integrity_secret" v-model="form.integrity_secret" type="password" class="field-input" required autocomplete="new-password">
                    <InputError :message="form.errors.integrity_secret" class="mt-2" />
                </div>
                <div>
                    <label for="events_secret" class="field-label">{{ __('Secreto de eventos') }}</label>
                    <input id="events_secret" v-model="form.events_secret" type="password" class="field-input" required autocomplete="new-password">
                    <InputError :message="form.errors.events_secret" class="mt-2" />
                </div>
            </div>
        </section>
    </div>
</template>
