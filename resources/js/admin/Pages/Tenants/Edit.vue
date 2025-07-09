<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import TenantForm from './Form.vue';
import type { Tenant } from '@/admin/Types/Tenancy';

const { tenant } = defineProps<{ tenant: Tenant }>();
const form = useForm<Tenant>(tenant);
</script>

<template>
    <Layout title="Editar Tenant">
        <ActionButtons enable-save @save="form.post(route('admin.tenants.update', tenant.id))"></ActionButtons>

        <TenantForm :form></TenantForm>
    </Layout>
</template>
