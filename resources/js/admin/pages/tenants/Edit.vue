<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/AdminLayout.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './TenantForm.vue';
import type { Tenant } from '@/shared/types/models/Tenant';
import type { DatabaseCredentials } from '@/shared/types/DatabaseCredentials';
import { update } from '@/actions/App/Http/Controllers/TenantController';
import tenantsRoutes from '@/routes/admin/tenants';

const { tenant, databaseCredentials, logo, signature, managesEntitySettings } = defineProps<{
    tenant: Tenant,
    databaseCredentials: DatabaseCredentials,
    logo: string | null,
    signature: string | null,
    managesEntitySettings: boolean
}>();

// PHP never populates $_FILES for PUT/PATCH requests, only POST, so a real
// PUT with the logo/signature file would silently drop it. Spoof the method
// instead: POST with `_method` so Laravel still routes it as an update.
const form = useForm({ ...tenant, _method: 'put' });
</script>

<template>
    <Layout :title="`Edit Tenant: '${tenant.name}' (${tenant.id})`">
        <template #actions>
            <ActionButtons create-route="admin.tenants.create" :create-href="tenantsRoutes.create().url" :back-href="tenantsRoutes.index().url"
                enable-submit @submit="form.post(update.url(tenant))"
                disable-new-window
                disable-duplicate-window
                disable-go-back
            ></ActionButtons>
        </template>

        <Form :form :database-credentials :logo :signature :manages-entity-settings></Form>
    </Layout>
</template>
