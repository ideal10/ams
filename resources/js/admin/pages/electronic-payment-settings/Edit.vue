<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './ElectronicPaymentSettingForm.vue';
import type { ElectronicPaymentSetting } from '@/shared/types/models/ElectronicPaymentSetting';
import { update } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';
import electronicPaymentSettingsRoutes from '@/routes/admin/electronic-payment-settings';

const { setting } = defineProps<{ setting: ElectronicPaymentSetting }>();

const form = useForm<ElectronicPaymentSetting>({
    tenant_id: setting.tenant_id,
    type: setting.type,
    is_active: setting.is_active,
    test_mode: setting.test_mode,
    entity_code: setting.entity_code,
    api_key: setting.api_key,
    service_code: setting.service_code,
    property_tax_service_code: setting.property_tax_service_code ?? '',
    ica_service_code: setting.ica_service_code ?? '',
    agreement_installment_service_code: setting.agreement_installment_service_code ?? '',
    other_collections_service_code: setting.other_collections_service_code ?? '',
    public_key: setting.public_key,
    private_key: setting.private_key,
    integrity_secret: setting.integrity_secret,
    events_secret: setting.events_secret,
});
</script>

<template>
    <Layout :title="`Edit Setting: '${setting.type}' (#${setting.id})`">
        <template #actions>
            <ActionButtons create-route="admin.electronic-payment-settings.create" :create-href="electronicPaymentSettingsRoutes.create().url" :back-href="electronicPaymentSettingsRoutes.index().url"
                enable-submit @submit="form.put(update({ tenant: setting.tenant_id as string, setting: setting.id as number }))"
                disable-new-window
                disable-duplicate-window
            ></ActionButtons>
        </template>

        <Form :form :tenant-name="setting.tenant?.name"></Form>
    </Layout>
</template>
