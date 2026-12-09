<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { index, showRun } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyHealthTenant, PropertyRepairRun } from '@/admin/types/PropertyHealth';

defineProps<{ tenant: PropertyHealthTenant; runs: LengthAwarePaginator<PropertyRepairRun> }>();
</script>

<template>
    <Layout :title="`Correction history: ${tenant.name ?? tenant.id}`">
        <template #actions>
            <Link :href="index(tenant.id)" class="btn btn-outline-secondary btn-sm">Back to property data health</Link>
        </template>

        <p v-if="runs.data.length === 0" class="text-body-secondary">No corrections have been applied to this tenant yet.</p>

        <Table v-else :headers="['When', 'Admin', 'Correction', 'Reason', 'Status']">
            <template #rows>
                <tr v-for="run in runs.data" :key="run.id">
                    <td class="text-center">{{ $print.dates.timestamp(run.created_at) }}</td>
                    <td class="text-center">{{ run.admin_name }}</td>
                    <td class="text-center"><Link :href="showRun({ tenant: tenant.id, run: run.id })">{{ run.action_key }}</Link></td>
                    <td>{{ run.reason }}</td>
                    <td class="text-center">
                        <span class="badge" :class="run.status === 'applied' ? 'text-bg-success' : 'text-bg-secondary'">{{ run.status }}</span>
                    </td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="runs"></PaginatorLinks>
    </Layout>
</template>
