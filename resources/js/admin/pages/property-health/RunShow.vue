<script setup lang="ts">
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { runs, revert } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type {
    PropertyHealthTenant,
    PropertyRepairConflict,
    PropertyRepairRun,
    PropertyRepairSnapshot,
} from '@/admin/types/PropertyHealth';

const { tenant, run, conflicts } = defineProps<{
    tenant: PropertyHealthTenant;
    run: PropertyRepairRun;
    snapshots: LengthAwarePaginator<PropertyRepairSnapshot>;
    conflicts: PropertyRepairConflict[];
}>();

const form = useForm<{ reason: string; overrides: string[] }>({ reason: '', overrides: [] });
const errors = computed(() => form.errors as Record<string, string | undefined>);
const canRevert = computed(() => run.status === 'applied');
const unresolved = computed(() => conflicts.filter((conflict) => !form.overrides.includes(conflict.key)));

function submit() {
    form.post(revert({ tenant: tenant.id, run: run.id }).url, { preserveScroll: true });
}

function changedColumns(snapshot: PropertyRepairSnapshot): string[] {
    const before = snapshot.before ?? {};
    const after = snapshot.after ?? {};

    return [...new Set([...Object.keys(before), ...Object.keys(after)])]
        .filter((column) => JSON.stringify(before[column]) !== JSON.stringify(after[column]));
}

function show(value: unknown): string {
    return value === null || value === undefined ? '—' : String(value);
}
</script>

<template>
    <Layout :title="`Correction ${run.action_key}`">
        <template #actions>
            <Link :href="runs(tenant.id)" class="btn btn-outline-secondary btn-sm">Back to correction history</Link>
        </template>

        <dl class="row">
            <dt class="col-sm-2">Applied by</dt>
            <dd class="col-sm-10">{{ run.admin_name }} on {{ $print.dates.timestamp(run.created_at) }}</dd>
            <dt class="col-sm-2">Reason</dt>
            <dd class="col-sm-10">{{ run.reason }}</dd>
            <dt class="col-sm-2">Status</dt>
            <dd class="col-sm-10">
                <span class="badge" :class="canRevert ? 'text-bg-success' : 'text-bg-secondary'">{{ run.status }}</span>
                <span v-if="!canRevert" class="ms-2">
                    reverted by {{ run.reverted_by_name }} on {{ $print.dates.timestamp(run.reverted_at) }}: {{ run.revert_reason }}
                </span>
            </dd>
        </dl>

        <h5>Rows touched</h5>

        <Table :headers="['#', 'Table', 'Row', 'Operation', 'Changed columns (before → after)']">
            <template #rows>
                <tr v-for="snapshot in snapshots.data" :key="snapshot.sequence">
                    <td class="text-center">{{ snapshot.sequence }}</td>
                    <td>{{ snapshot.table_name }}</td>
                    <td><code>{{ snapshot.row_id }}</code></td>
                    <td class="text-center">{{ snapshot.operation }}</td>
                    <td>
                        <template v-if="snapshot.operation === 'updated'">
                            <div v-for="column in changedColumns(snapshot)" :key="column">
                                <strong>{{ column }}</strong>: {{ show(snapshot.before?.[column]) }} → {{ show(snapshot.after?.[column]) }}
                            </div>
                        </template>
                        <span v-else class="text-body-secondary">
                            {{ snapshot.operation === 'created' ? 'row created' : 'row deleted (full copy stored)' }}
                        </span>
                    </td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="snapshots"></PaginatorLinks>

        <template v-if="canRevert">
            <hr>
            <h5>Revert this correction</h5>

            <div v-if="conflicts.length" class="alert alert-warning">
                <p class="mb-2">
                    These rows were changed after this correction. Reverting them would overwrite that later work, so
                    each one is skipped unless you tick it.
                </p>
                <div v-for="conflict in conflicts" :key="conflict.key" class="form-check">
                    <input :id="`override-${conflict.key}`" v-model="form.overrides" class="form-check-input" type="checkbox" :value="conflict.key">
                    <label :for="`override-${conflict.key}`" class="form-check-label">
                        Overwrite <code>{{ conflict.key }}</code>
                        <span v-if="conflict.actual === null">(the row no longer exists)</span>
                        <span v-else-if="conflict.expected === null">(the row exists again)</span>
                    </label>
                </div>
            </div>

            <form @submit.prevent="submit">
                <label class="form-label" for="revert-reason">Why is this being reverted?</label>
                <textarea id="revert-reason" v-model="form.reason" class="form-control mb-2" rows="2" :class="{ 'is-invalid': form.errors.reason }"></textarea>
                <div v-if="form.errors.reason" class="invalid-feedback d-block mb-2">{{ form.errors.reason }}</div>
                <div v-if="errors.conflicts" class="text-danger mb-2">{{ errors.conflicts }}</div>
                <div v-if="errors.run" class="text-danger mb-2">{{ errors.run }}</div>

                <button type="submit" class="btn btn-danger" :disabled="form.processing || unresolved.length > 0">
                    Revert correction
                </button>
                <span v-if="unresolved.length" class="ms-2 text-body-secondary">Tick every changed row above to continue.</span>
            </form>
        </template>
    </Layout>
</template>
