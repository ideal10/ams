<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './ElectronicPaymentSettingForm.vue';
import type { ElectronicPaymentSetting } from '@/shared/types/models/ElectronicPaymentSetting';
import { update } from '@/actions/App/Admin/Http/Controllers/ElectronicPaymentSettingController';

const { setting, tenants } = defineProps<{
    setting: ElectronicPaymentSetting;
    tenants: { id: string; name: string }[];
}>();

const form = useForm<ElectronicPaymentSetting>({
    tenant_id: setting.tenant_id,
    type: setting.type,
    is_active: setting.is_active,
    test_mode: setting.test_mode,
    entity_code: setting.entity_code,
    api_key: setting.api_key,
    service_code: setting.service_code,
});
</script>

<template>
    <Layout :title="`Edit Setting: '${setting.type}' (#${setting.id})`">
        <template #actions>
            <ActionButtons
                enable-submit @submit="form.put(update(setting).url)"
                disable-new-window
                disable-duplicate-window
            ></ActionButtons>
        </template>

        <Form :form :tenants></Form>
    </Layout>
</template>
