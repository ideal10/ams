<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import FindingReview from '@/admin/components/property-health/FindingReview.vue';
import { index, showCheck } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';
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
    check: PropertyHealthCheck & { explanation: PropertyHealthExplanation; columns: Record<string, string>; capped: boolean; repairs: string[] };
    findings: LengthAwarePaginator<PropertyHealthFinding>;
    showDismissed: boolean;
    dismissedCount: number;
}>();

const reviewing = ref<string | null>(null);

function toggle(finding: PropertyHealthFinding) {
    const key = `${finding.subject_type}:${finding.subject_id}`;
    reviewing.value = reviewing.value === key ? null : key;
}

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

        <div class="d-flex align-items-center mb-2">
            <h5 class="mb-0 me-3">
                {{ findings.total }} {{ showDismissed ? 'dismissed' : '' }} {{ findings.total === 1 ? 'finding' : 'findings' }}
            </h5>
            <Link v-if="showDismissed" :href="showCheck({ tenant: tenant.id, check: check.key })" class="btn btn-outline-secondary btn-sm">Back to open findings</Link>
            <Link v-else-if="dismissedCount > 0" :href="showCheck({ tenant: tenant.id, check: check.key }, { query: { dismissed: 1 } })" class="btn btn-outline-secondary btn-sm">
                Show {{ dismissedCount }} dismissed
            </Link>
        </div>

        <div v-if="check.capped" class="alert alert-warning">
            Only the first {{ findings.total }} findings are shown. Fix or dismiss some and scan again to see the rest.
        </div>

        <p v-if="findings.data.length === 0" class="text-body-secondary">Nothing to review: this check found no problems.</p>

        <Table v-else :headers="['Row', ...Object.values(check.columns), '']">
            <template #rows>
                <template v-for="finding in findings.data" :key="`${finding.subject_type}:${finding.subject_id}`">
                    <tr>
                        <td><code>{{ finding.subject_id }}</code><div class="text-body-secondary small">{{ finding.subject_type }}</div></td>
                        <td v-for="column in Object.keys(check.columns)" :key="column">{{ show(finding.evidence[column]) }}</td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-outline-primary btn-sm" @click="toggle(finding)">
                                {{ reviewing === `${finding.subject_type}:${finding.subject_id}` ? 'Close' : 'Review' }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="reviewing === `${finding.subject_type}:${finding.subject_id}`">
                        <td :colspan="Object.keys(check.columns).length + 2">
                            <FindingReview :tenant-id="tenant.id" :check-key="check.key" :finding="finding" :has-repairs="check.repairs.length > 0"></FindingReview>
                        </td>
                    </tr>
                </template>
            </template>
        </Table>

        <PaginatorLinks :paginator="findings"></PaginatorLinks>
    </Layout>
</template>
