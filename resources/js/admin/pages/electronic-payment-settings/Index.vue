<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import type { ElectronicPaymentSetting } from '@/shared/types/models/ElectronicPaymentSetting';
import { create, edit, destroy as destroyEps } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';

defineProps<{
    settings: ElectronicPaymentSetting[];
    unreachableTenants: { id: string; name: string }[];
}>();

const route = (setting: ElectronicPaymentSetting) => ({ tenant: setting.tenant_id as string, setting: setting.id as number });

function destroy(setting: ElectronicPaymentSetting) {
    if (!confirm(`Delete "${setting.type}" setting?`)) return;
    router.delete(destroyEps(route(setting)));
}
</script>

<template>
    <Layout title="Electronic Payment Settings">
        <template #actions>
            <ActionButtons enable-create disable-new-window disable-duplicate-window
                @create="router.get(create())"
            ></ActionButtons>
        </template>

        <div v-if="unreachableTenants.length" class="alert alert-warning" role="alert">
            Could not read the settings of: {{ unreachableTenants.map((t) => t.name).join(', ') }}.
        </div>

        <Table :headers="['ID', 'Tenant', 'Type', 'Active', 'Test Mode', 'Created At', 'Actions']">
            <template #rows>
                <tr v-for="setting in settings" :key="setting.id" @dblclick="router.get(edit(route(setting)))">
                    <td class="text-center">{{ setting.id }}</td>
                    <td class="text-center">{{ setting.tenant?.name ?? '—' }}</td>
                    <td class="text-center">{{ setting.type }}</td>
                    <td class="text-center">{{ setting.is_active ? 'Yes' : 'No' }}</td>
                    <td class="text-center">{{ setting.test_mode ? 'Yes' : 'No' }}</td>
                    <td class="text-center">{{ $print.dates.timestamp(setting.created_at) }}</td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-secondary me-1" @click="router.get(edit(route(setting)))">Edit</button>
                        <button class="btn btn-sm btn-outline-danger" @click="destroy(setting)">Delete</button>
                    </td>
                </tr>
            </template>
        </Table>
    </Layout>
</template>
