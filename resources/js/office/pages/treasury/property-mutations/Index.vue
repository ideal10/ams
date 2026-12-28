<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import { usePermissions } from '@/office/composables/usePermissions';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, index, show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyMutationController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import {
    propertyMutationStatusVariants,
    type Option,
    type PropertyMutationListItem,
    type PropertyMutationStatus,
} from '@/office/types/treasury/PropertyMutation';

const props = defineProps<{
    mutations: LengthAwarePaginator<PropertyMutationListItem>;
    filters: { status?: PropertyMutationStatus | null };
    statuses: Option<PropertyMutationStatus>[];
}>();

const status = ref(props.filters.status ?? '');

const statusLabels = Object.fromEntries(props.statuses.map((option) => [option.value, option.label]));

const statusOptions = [{ value: '', label: 'Todos' }, ...props.statuses];

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'status', label: 'Estado' },
    { key: 'lines_count', label: 'Líneas' },
    { key: 'document_filename', label: 'Soporte' },
    { key: 'created_at', label: 'Registrada' },
    { key: 'applied_at', label: 'Aplicada' },
    { key: 'actions', label: '', align: 'right' },
];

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

        <ResourceFilters>
            <UiSelect id="status" v-model="status" label="Estado" :options="statusOptions" @update:model-value="filter"></UiSelect>
        </ResourceFilters>

        <UiTable
            :columns="columns"
            :rows="mutations.data"
            empty="Sin mutaciones. Registre una mutación para cancelar e inscribir datos de predios con su documento soporte."
            openable
            @open="(item: PropertyMutationListItem) => router.get(show(item.id).url)"
        >
            <template #cell-status="{ row }">
                <StatusBadge :label="statusLabels[row.status]" :variant="propertyMutationStatusVariants[row.status as PropertyMutationStatus]"></StatusBadge>
            </template>
            <template #cell-document_filename="{ row }">{{ row.document_filename ?? '—' }}</template>
            <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }} — {{ row.creator?.name ?? '—' }}</template>
            <template #cell-applied_at="{ row }">{{ row.applied_at ? `${formatDate(row.applied_at)} — ${row.applier?.name ?? '—'}` : '—' }}</template>
            <template #cell-actions="{ row }">
                <UiButton size="sm" :href="show(row.id).url">Ver</UiButton>
            </template>
        </UiTable>

        <PaginatorLinks v-if="mutations.data.length > 0" :paginator="mutations"></PaginatorLinks>
    </Layout>
</template>
