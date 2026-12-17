<script setup lang="ts">
import { computed } from 'vue';
import { UiAlert, UiButton, UiEmpty, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { useTableState } from '@/office/composables/useTableState';
import { show } from '@/actions/App/Office/Http/Controllers/Treasury/FinancieroPostingController';
import { formatDatetime } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type {
    FinancieroPostingFilters,
    FinancieroPostingOperation,
    FinancieroPostingOption,
    FinancieroPostingRow,
    FinancieroPostingStatus,
} from '@/office/types/treasury/FinancieroPosting';

const props = defineProps<{
    postings: LengthAwarePaginator<FinancieroPostingRow>;
    filters: FinancieroPostingFilters;
    statuses: FinancieroPostingOption<FinancieroPostingStatus>[];
    operations: FinancieroPostingOption<FinancieroPostingOperation>[];
    sources: FinancieroPostingOption[];
}>();

const { state } = useTableState({ status: undefined, operation: undefined, source: undefined, attention: undefined, identification: undefined, from: undefined, to: undefined });

const withAll = (label: string, options: FinancieroPostingOption[]) => [{ value: '', label }, ...options.map((option) => ({ value: String(option.value), label: option.label }))];
const statusOptions = computed(() => withAll('Todos', props.statuses));
const operationOptions = computed(() => withAll('Todas', props.operations));
const sourceOptions = computed(() => withAll('Todos', props.sources));
const attentionOptions = [{ value: '', label: 'Todas' }, { value: '1', label: 'Requieren atención' }];

const columns: UiColumn[] = [
    { key: 'created_at', label: 'Fecha' },
    { key: 'source_label', label: 'Documento' },
    { key: 'operation_label', label: 'Operación' },
    { key: 'status_label', label: 'Estado' },
    { key: 'attempts', label: 'Intentos', align: 'right' },
    { key: 'last_error', label: 'Último error' },
    { key: 'actions', label: '', align: 'right', fit: true },
];
</script>

<template>
    <Layout title="Contabilización en Financiero">
        <UiAlert tone="info">
            Lo que AMS debe registrar en la contabilidad de Financiero por cada pago, abono, prescripción o
            exoneración. Una contabilización fallida puede reintentarse: Financiero no la registra dos veces.
            Las que requieren registro manual se registran en Financiero y luego se marcan aquí como registradas.
        </UiAlert>

        <ResourceFilters>
            <UiSelect id="filter-status" label="Estado" class="w-full sm:w-44" :options="statusOptions" :model-value="state.status ?? ''" @update:model-value="state.status = $event === '' ? undefined : $event"></UiSelect>
            <UiSelect id="filter-operation" label="Operación" class="w-full sm:w-44" :options="operationOptions" :model-value="state.operation ?? ''" @update:model-value="state.operation = $event === '' ? undefined : $event"></UiSelect>
            <UiSelect id="filter-source" label="Documento" class="w-full sm:w-44" :options="sourceOptions" :model-value="state.source ?? ''" @update:model-value="state.source = $event === '' ? undefined : $event"></UiSelect>
            <UiSelect id="filter-attention" label="Atención" class="w-full sm:w-44" :options="attentionOptions" :model-value="state.attention ?? ''" @update:model-value="state.attention = $event === '' ? undefined : $event"></UiSelect>
            <FilterField id="filter-identification" v-model="state.identification" label="Identificación"></FilterField>
            <FilterField id="filter-from" v-model="state.from" label="Desde" type="date"></FilterField>
            <FilterField id="filter-to" v-model="state.to" label="Hasta" type="date"></FilterField>
        </ResourceFilters>

        <UiEmpty v-if="postings.data.length === 0" title="Sin contabilizaciones." text="Ajusta los filtros."></UiEmpty>

        <template v-else>
            <UiTable :columns="columns" :rows="postings.data">
                <template #cell-created_at="{ row }">{{ formatDatetime(row.created_at) }}</template>
                <template #cell-source_label="{ row }">
                    <div>{{ row.source_label }}</div>
                    <div class="text-note text-muted">{{ row.document }}</div>
                </template>
                <template #cell-status_label="{ row }"><StatusBadge :label="row.status_label" :variant="row.status_variant"></StatusBadge></template>
                <template #cell-last_error="{ row }">
                    <span class="block max-w-80 truncate text-note" :title="row.last_error ?? ''">{{ row.last_error ?? '—' }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <UiButton size="sm" label="Ver" :href="show(row.id).url"></UiButton>
                </template>
            </UiTable>

            <PaginatorLinks :paginator="postings"></PaginatorLinks>
        </template>
    </Layout>
</template>
