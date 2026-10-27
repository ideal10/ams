<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { usePermissions } from '@/private/composables/usePermissions';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { create, index, show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyMutationController';
import { formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import {
    propertyMutationStatusVariants,
    type Option,
    type PropertyMutationListItem,
    type PropertyMutationStatus,
} from '@/private/types/treasury/PropertyMutation';

const props = defineProps<{
    mutations: LengthAwarePaginator<PropertyMutationListItem>;
    filters: { status?: PropertyMutationStatus | null };
    statuses: Option<PropertyMutationStatus>[];
}>();

const status = ref(props.filters.status ?? '');

const statusLabels = Object.fromEntries(props.statuses.map((option) => [option.value, option.label]));

function filter() {
    router.get(index({ query: status.value ? { status: status.value } : {} }), {}, { preserveState: true });
}

const { can } = usePermissions();
</script>

<template>
    <Layout title="Mutaciones Prediales (Cancela / Inscribe)">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.property_mutations.create')" @create="router.get(create())"></ActionButtons>
        </template>

        <div class="row g-2 align-items-end mb-3">
            <div class="col-auto">
                <label class="form-label small mb-0" for="status">Estado</label>
                <select id="status" v-model="status" class="form-select form-select-sm" @change="filter">
                    <option value="">Todos</option>
                    <option v-for="option in statuses" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </div>
        </div>

        <ResourceTable
            :paginator="mutations"
            empty-title="Sin mutaciones"
            empty-message="Registre una mutación para cancelar e inscribir datos de predios con su documento soporte."
        >
            <template #headers>
                <th>#</th>
                <th>Estado</th>
                <th>Líneas</th>
                <th>Soporte</th>
                <th>Registrada</th>
                <th>Aplicada</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="item in items" :key="item.id">
                    <td>{{ item.consecutive }}</td>
                    <td>
                        <StatusBadge :label="statusLabels[item.status]" :variant="propertyMutationStatusVariants[item.status as PropertyMutationStatus]"></StatusBadge>
                    </td>
                    <td>{{ item.lines_count }}</td>
                    <td>{{ item.document_filename ?? '—' }}</td>
                    <td>{{ formatDate(item.created_at) }} — {{ item.creator?.name ?? '—' }}</td>
                    <td>{{ item.applied_at ? `${formatDate(item.applied_at)} — ${item.applier?.name ?? '—'}` : '—' }}</td>
                    <td class="text-end">
                        <Link :href="show(item.id).url" class="btn btn-sm btn-outline-secondary">Ver</Link>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
