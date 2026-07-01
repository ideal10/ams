<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './TenantForm.vue';
import type { Tenant } from '@/shared/types/models/Tenant';
import { store } from '@/actions/App/Admin/Http/Controllers/TenantController';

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
    payment_processors: { wompi: null, ecollect: null, nuvei: null },
    test_payment_processors: { wompi: null, ecollect: null, nuvei: null },
    legacy_database_credentials: { database: null, username: null, password: null, host: null },
    domains: [{ domain: '' }],
});
</script>

<template>
    <Layout title="Create Tenant">
        <template #actions>
            <ActionButtons
                enable-submit @submit="form.post(store().url)"
                disable-new-window
                disable-duplicate-window
            ></ActionButtons>
        </template>

        <Form :form></Form>
    </Layout>
</template>
