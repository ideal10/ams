<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/AdminLayout.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './ElectronicPaymentSettingForm.vue';
import type { ElectronicPaymentSetting } from '@/shared/types/models/ElectronicPaymentSetting';
import { store } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';
import electronicPaymentSettingsRoutes from '@/routes/admin/electronic-payment-settings';

defineProps<{ tenants: { id: string; name: string }[] }>();

const form = useForm<ElectronicPaymentSetting>({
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
    <Layout title="Create Electronic Payment Setting">
        <template #actions>
            <ActionButtons create-route="admin.electronic-payment-settings.create" :create-href="electronicPaymentSettingsRoutes.create().url" :back-href="electronicPaymentSettingsRoutes.index().url"
                enable-submit @submit="form.post(store())"
                disable-new-window
                disable-duplicate-window
                disable-go-back
            ></ActionButtons>
        </template>

        <Form :form :tenants></Form>
    </Layout>
</template>
