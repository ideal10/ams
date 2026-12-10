<script setup lang="ts">
import { reactive } from 'vue';
import { Link, useHttp } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import { index as tenantsIndex } from '@/actions/App/Admin/Http/Controllers/TenantController';
import { count, runs, showCheck, showRun } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';
import {
    severityClasses,
    severityLabels,
    type PropertyHealthCategory,
    type PropertyHealthTenant,
    type PropertyRepairRun,
} from '@/admin/types/PropertyHealth';

interface ScanState {
    status: 'idle' | 'scanning' | 'done' | 'failed';
    count?: number;
    dismissed?: number;
    capped?: boolean;
}

const { tenant, categories } = defineProps<{
    tenant: PropertyHealthTenant;
    recentRuns: PropertyRepairRun[];
    categories: PropertyHealthCategory[];
}>();

const http = useHttp<Record<string, never>, { count: number; dismissed: number; capped: boolean }>({});
const scans = reactive<Record<string, ScanState>>(
    Object.fromEntries(categories.flatMap((category) => category.checks.map((check) => [check.key, { status: 'idle' } as ScanState]))),
);

function scan(key: string): Promise<void> {
    scans[key] = { status: 'scanning' };

    return new Promise((resolve) => {
        http.get(count({ tenant: tenant.id, check: key }).url, {
            onSuccess: (response) => {
                scans[key] = { status: 'done', count: response.count, dismissed: response.dismissed, capped: response.capped };
                resolve();
            },
            onError: () => {
                scans[key] = { status: 'failed' };
                resolve();
            },
        });
    });
}

async function scanCategory(category: PropertyHealthCategory) {
    for (const check of category.checks) {
        await scan(check.key);
    }
}

async function scanAll() {
    for (const category of categories) {
        await scanCategory(category);
    }
}
</script>

<template>
    <Layout :title="`Property data health: ${tenant.name ?? tenant.id}`">
        <template #actions>
            <Link :href="tenantsIndex()" class="btn btn-outline-secondary btn-sm me-2">Back to tenants</Link>
            <Link :href="runs(tenant.id)" class="btn btn-outline-primary btn-sm me-2">Correction history</Link>
            <button type="button" class="btn btn-primary btn-sm" @click="scanAll">Scan everything</button>
        </template>

        <div class="alert alert-info">
            Scanning only reads data. Nothing is changed unless you choose a correction, preview it, give a reason and
            confirm; every correction is stored with a full snapshot so it can be reverted from the correction history.
            A finding is not necessarily a mistake: each check says whether it is safe to ignore.
        </div>

        <section v-for="category in categories" :key="category.key" class="mb-4">
            <div class="d-flex align-items-center mb-2">
                <h5 class="mb-0 me-3">{{ category.title }}</h5>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="scanCategory(category)">Scan this section</button>
            </div>

            <div class="list-group">
                <div v-for="check in category.checks" :key="check.key" class="list-group-item d-flex align-items-start gap-3">
                    <div class="flex-grow-1">
                        <Link :href="showCheck({ tenant: tenant.id, check: check.key })" class="fw-semibold">{{ check.title }}</Link>
                        <span class="badge ms-2" :class="severityClasses[check.severity]">{{ severityLabels[check.severity] }}</span>
                        <div class="text-body-secondary small">{{ check.summary }}</div>
                    </div>

                    <div class="text-end" style="min-width: 8rem;">
                        <span v-if="scans[check.key].status === 'scanning'" class="spinner-border spinner-border-sm" role="status" aria-label="Scanning"></span>
                        <span v-else-if="scans[check.key].status === 'failed'" class="text-danger">Scan failed</span>
                        <template v-else-if="scans[check.key].status === 'done'">
                            <span v-if="scans[check.key].count === 0" class="text-success">
                                No findings<span v-if="scans[check.key].dismissed" class="text-body-secondary"> ({{ scans[check.key].dismissed }} dismissed)</span>
                            </span>
                            <Link v-else :href="showCheck({ tenant: tenant.id, check: check.key })">
                                {{ scans[check.key].capped ? `${scans[check.key].count}+` : scans[check.key].count }} found
                            </Link>
                        </template>
                        <button v-else type="button" class="btn btn-outline-primary btn-sm" @click="scan(check.key)">Scan</button>
                    </div>
                </div>
            </div>
        </section>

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
