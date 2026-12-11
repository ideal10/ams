<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, update } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import SettingForm, { type PaymentSettingFormData } from './ElectronicPaymentSettingForm.vue';

/** The setting, its credentials flattened to top-level keys, and its tenant; the tenants it can move to. */
const props = defineProps<{
    setting: Partial<Record<keyof PaymentSettingFormData, string | boolean | null>> & {
        id: number;
        tenant_id: string;
        tenant?: { id: string; name: string };
        type: string;
    };
    tenants: { id: string; name: string }[];
}>();

const text = (key: keyof PaymentSettingFormData): string => {
    const value = props.setting[key];

    return typeof value === 'string' ? value : '';
};

const form = useForm<PaymentSettingFormData>({
    tenant_id: props.setting.tenant_id,
    type: props.setting.type,
    is_active: !!props.setting.is_active,
    test_mode: !!props.setting.test_mode,
    entity_code: text('entity_code'),
    api_key: text('api_key'),
    service_code: text('service_code'),
    property_tax_service_code: text('property_tax_service_code'),
    ica_service_code: text('ica_service_code'),
    agreement_installment_service_code: text('agreement_installment_service_code'),
    other_collections_service_code: text('other_collections_service_code'),
    public_key: text('public_key'),
    private_key: text('private_key'),
    integrity_secret: text('integrity_secret'),
    events_secret: text('events_secret'),
});

function submit(): void {
    form.put(update.url(props.setting.id));
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Editar configuración de pagos')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form @submit.prevent="submit">
                    <SettingForm :form :tenants />

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ __('Actualizar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
