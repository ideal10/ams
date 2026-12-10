<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { index } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import {
    severityClasses,
    severityLabels,
    type PropertyHealthCheck,
    type PropertyHealthExplanation,
    type PropertyHealthFinding,
    type PropertyHealthTenant,
} from '@/admin/types/PropertyHealth';

defineProps<{
    tenant: PropertyHealthTenant;
    check: PropertyHealthCheck & { explanation: PropertyHealthExplanation; columns: Record<string, string>; capped: boolean };
    findings: LengthAwarePaginator<PropertyHealthFinding>;
}>();

function show(value: unknown): string {
    return value === null || value === undefined || value === '' ? '—' : String(value);
}
</script>

<template>
    <Layout :title="check.title">
        <template #actions>
            <Link :href="index(tenant.id)" class="btn btn-outline-secondary btn-sm">Back to property data health</Link>
        </template>

        <span class="badge mb-3" :class="severityClasses[check.severity]">{{ severityLabels[check.severity] }}</span>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100"><div class="card-body">
                    <h6 class="card-title">What this is</h6>
                    <p class="card-text mb-0">{{ check.explanation.what }}</p>
                </div></div>
            </div>
            <div class="col-md-6">
                <div class="card h-100"><div class="card-body">
                    <h6 class="card-title">Why it matters</h6>
                    <p class="card-text mb-0">{{ check.explanation.why }}</p>
                </div></div>
            </div>
            <div class="col-md-6">
                <div class="card h-100"><div class="card-body">
                    <h6 class="card-title">What happens today</h6>
                    <p class="card-text mb-0">{{ check.explanation.today }}</p>
                </div></div>
            </div>
            <div class="col-md-6">
                <div class="card h-100"><div class="card-body">
                    <h6 class="card-title">Can it be ignored?</h6>
                    <p class="card-text mb-0">{{ check.explanation.safe_to_ignore }}</p>
                </div></div>
            </div>
        </div>

        <h5>{{ findings.total }} {{ findings.total === 1 ? 'finding' : 'findings' }}</h5>

        <div v-if="check.capped" class="alert alert-warning">
            Only the first {{ findings.total }} findings are shown. Fix or dismiss some and scan again to see the rest.
        </div>

        <p v-if="findings.data.length === 0" class="text-body-secondary">Nothing to review: this check found no problems.</p>

        <Table v-else :headers="['Row', ...Object.values(check.columns)]">
            <template #rows>
                <tr v-for="finding in findings.data" :key="`${finding.subject_type}:${finding.subject_id}`">
                    <td><code>{{ finding.subject_id }}</code><div class="text-body-secondary small">{{ finding.subject_type }}</div></td>
                    <td v-for="column in Object.keys(check.columns)" :key="column">{{ show(finding.evidence[column]) }}</td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="findings"></PaginatorLinks>
    </Layout>
</template>
