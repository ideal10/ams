<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './TenantForm.vue';
import type { Tenant } from '@/shared/types/models/Tenant';
import type { DatabaseCredentials } from '@/shared/types/DatabaseCredentials';
import { update } from '@/actions/App/Http/Controllers/TenantController';
import tenantsRoutes from '@/routes/admin/tenants';

const { tenant, databaseCredentials } = defineProps<{
    tenant: Tenant,
    databaseCredentials: DatabaseCredentials
}>();

const form = useForm({ ...tenant });
</script>

<template>
    <Layout :title="`Edit Tenant: '${tenant.name}' (${tenant.id})`">
        <template #actions>
            <ActionButtons create-route="admin.tenants.create" :create-href="tenantsRoutes.create().url" :back-href="tenantsRoutes.index().url"
                enable-submit @submit="form.put(update.url(tenant))"
                disable-new-window
                disable-duplicate-window
            ></ActionButtons>
        </template>

        <Form :form :database-credentials></Form>
    </Layout>
</template>
