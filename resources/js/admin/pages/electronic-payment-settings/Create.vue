<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import SettingForm, { type PaymentSettingFormData } from './ElectronicPaymentSettingForm.vue';

defineProps<{ tenants: { id: string; name: string }[] }>();

const form = useForm<PaymentSettingFormData>({
    tenant_id: '',
    type: '',
    is_active: true,
    test_mode: false,
    entity_code: '',
    api_key: '',
    service_code: '',
    property_tax_service_code: '',
    ica_service_code: '',
    agreement_installment_service_code: '',
    other_collections_service_code: '',
    public_key: '',
    private_key: '',
    integrity_secret: '',
    events_secret: '',
});
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Nueva configuración de pagos')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form @submit.prevent="form.post(store.url())">
                    <SettingForm :form :tenants />

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
