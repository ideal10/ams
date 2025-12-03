<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Form from './Form.vue';
import type { Tenant } from '@/admin/types/Tenant';

const { tenant } = defineProps<{ tenant: Tenant }>();
const form = useForm<Tenant>(tenant);
</script>

<template>
    <Layout title="Edit Tenant">
        <template #actions>
            <ActionButtons enable-submit @submit="form.post(route('admin.tenants.update', tenant.id))" disable-new-window disable-duplicate-window></ActionButtons>
        </template>

        <Form :form></Form>
    </Layout>
</template>
