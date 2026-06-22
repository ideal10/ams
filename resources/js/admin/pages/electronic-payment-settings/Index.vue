<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import type { ElectronicPaymentSetting } from '@/shared/types/models/ElectronicPaymentSetting';

const routePrefix = 'admin.electronic-payment-settings';

defineProps<{ settings: ElectronicPaymentSetting[] }>();

function destroy(setting: ElectronicPaymentSetting) {
    if (!confirm(`Delete "${setting.type}" setting?`)) return;
    router.delete(route(routePrefix + '.destroy', setting.id));
}
</script>

<template>
    <Layout title="Electronic Payment Settings">
        <template #actions>
            <ActionButtons enable-create disable-new-window disable-duplicate-window disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <Table :headers="['ID', 'Tenant', 'Type', 'Active', 'Test Mode', 'Created At', 'Actions']">
            <template #rows>
                <tr v-for="setting in settings" :key="setting.id" @dblclick="router.get(route(routePrefix + '.edit', setting.id))">
                    <td class="text-center">{{ setting.id }}</td>
                    <td class="text-center">{{ (setting as any).tenant?.name ?? '—' }}</td>
                    <td class="text-center">{{ setting.type }}</td>
                    <td class="text-center">{{ setting.is_active ? 'Yes' : 'No' }}</td>
                    <td class="text-center">{{ setting.test_mode ? 'Yes' : 'No' }}</td>
                    <td class="text-center">{{ $print.dates.timestamp(setting.created_at) }}</td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-secondary me-1" @click="router.get(route(routePrefix + '.edit', setting.id))">Edit</button>
                        <button class="btn btn-sm btn-outline-danger" @click="destroy(setting)">Delete</button>
                    </td>
                </tr>
            </template>
        </Table>
    </Layout>
</template>
