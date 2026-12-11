<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/AdminLayout.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './TenantForm.vue';
import type { Tenant } from '@/shared/types/models/Tenant';
import { store } from '@/actions/App/Http/Controllers/TenantController';
import tenantsRoutes from '@/routes/admin/tenants';

const form = useForm<Tenant>({
    name: '',
    entity: '',
    department: '',
    identification_number: '',
    slogan: '',
    address: '',
    email: '',
    website: '',
    phone_number: '',
    bank_account: '',
    domains: [{ domain: '' }],
});
</script>

<template>
    <Layout title="Create Tenant">
        <template #actions>
            <ActionButtons create-route="admin.tenants.create" :create-href="tenantsRoutes.create().url" :back-href="tenantsRoutes.index().url"
                enable-submit @submit="form.post(store())"
                disable-new-window
                disable-duplicate-window
                disable-go-back
            ></ActionButtons>
        </template>

        <Form :form></Form>
    </Layout>
</template>
