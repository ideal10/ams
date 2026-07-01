<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './TenantForm.vue';
import type { Tenant } from '@/shared/types/models/Tenant';
import type { DatabaseCredentials } from '@/shared/types/DatabaseCredentials';
import { update } from '@/actions/App/Admin/Http/Controllers/TenantController';

const { tenant, databaseCredentials } = defineProps<{
    tenant: Tenant,
    databaseCredentials: DatabaseCredentials
}>();

const form = useForm(tenant);
</script>

<template>
    <Layout :title="`Edit Tenant: '${tenant.name}' (${tenant.id})`">
        <template #actions>
            <ActionButtons
                enable-submit @submit="form.put(update(tenant).url)"
                disable-new-window
                disable-duplicate-window
            ></ActionButtons>
        </template>

        <Form :form :database-credentials></Form>
    </Layout>
</template>
