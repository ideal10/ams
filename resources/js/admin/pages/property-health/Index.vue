<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import { index as tenantsIndex } from '@/actions/App/Admin/Http/Controllers/TenantController';
import { runs, showRun } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';
import type { PropertyHealthTenant, PropertyRepairRun } from '@/admin/types/PropertyHealth';

defineProps<{ tenant: PropertyHealthTenant; recentRuns: PropertyRepairRun[] }>();
</script>

<template>
    <Layout :title="`Property data health: ${tenant.name ?? tenant.id}`">
        <template #actions>
            <Link :href="tenantsIndex()" class="btn btn-outline-secondary btn-sm me-2">Back to tenants</Link>
            <Link :href="runs(tenant.id)" class="btn btn-outline-primary btn-sm">Correction history</Link>
        </template>

        <div class="alert alert-info">
            Nothing here changes data on its own. Every correction is previewed first, needs a reason and a typed
            confirmation, and is stored with a full snapshot so it can be reverted from the correction history.
        </div>

        <h5>Latest corrections</h5>

        <p v-if="recentRuns.length === 0" class="text-body-secondary">No corrections have been applied to this tenant yet.</p>

        <Table v-else :headers="['When', 'Admin', 'Correction', 'Reason', 'Status']">
            <template #rows>
                <tr v-for="run in recentRuns" :key="run.id">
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
    </Layout>
</template>
