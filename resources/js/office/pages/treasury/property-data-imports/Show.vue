<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, usePoll } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiAlert, UiDetails, UiPanel, UiSelect, UiTable } from '@ideal10/stylebook';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import BackgroundJobStateBadge from '@/office/components/status/BackgroundJobStateBadge.vue';
import { SEARCH_DEBOUNCE_MS } from '@/office/composables/useTableState';
import { file as downloadFile } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyDataImportResultController';
import { formatDate } from '@/office/formatting';
import type { BackgroundJobState } from '@/office/types/BackgroundJobState';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import propertyDataImportsRoutes from '@/routes/office/treasury/property_data_imports';

interface Detail {
    id: number;
    line: number | null;
    exception: string | null;
    cadastral_code: string | null;
    owner_name: string | null;
    document: string | null;
    address: string | null;
    appraisal_value: number | null;
    stratum: string | null;
}

type DetailFilter = 'none' | 'all' | 'ok' | 'error';

const props = defineProps<{
    import: {
        id: number;
        readable_type: string;
        status: BackgroundJobState;
        filename: string;
        exception: string | null;
        finished_at: string | null;
        created_at: string;
    };
    details: LengthAwarePaginator<Detail>;
    error_count: number;
    detail_counts: Record<Exclude<DetailFilter, 'none'>, number>;
    filters: { type: DetailFilter; search: string };
}>();

const isRunning = computed(() => props.import.status === 'pending' || props.import.status === 'processing');

const { stop: stopPolling } = usePoll(4000, { only: ['import', 'details', 'error_count', 'detail_counts', 'filters'] }, { autoStart: isRunning.value });

watch(isRunning, (running) => {
    if (!running) {
        stopPolling();
    }
});

/** Reload the details keeping the other query params; leaving `type` out lets the server pick the default for the current status. */
function reloadDetails(changes: Record<string, string | undefined>) {
    const query = Object.fromEntries(new URLSearchParams(window.location.search));

    router.reload({ data: { ...query, ...changes, page: undefined } });
}

const typeFilter = computed({
    get: () => props.filters.type,
    set: (type: DetailFilter) => reloadDetails({ type }),
});

const search = ref<string | undefined>(props.filters.search || undefined);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => reloadDetails({ search: value }), SEARCH_DEBOUNCE_MS);
});

onBeforeUnmount(() => clearTimeout(searchTimer));

const summaryItems = computed(() => [
    { label: 'Tipo', value: props.import.readable_type },
    { label: 'Errores', value: String(props.error_count) },
    { label: 'Creado', value: formatDate(props.import.created_at) },
    { label: 'Finalizado', value: props.import.finished_at ? formatDate(props.import.finished_at) : '—' },
]);

const typeOptions = computed(() => [
    { value: 'none', label: 'Ninguno' },
    { value: 'all', label: `Todos (${props.detail_counts.all})` },
    { value: 'ok', label: `OK (${props.detail_counts.ok})` },
    { value: 'error', label: `Errores (${props.detail_counts.error})` },
]);

const columns = [
    { key: 'line', label: 'Línea' },
    { key: 'cadastral_code', label: 'Código Catastral' },
    { key: 'owner_name', label: 'Propietario' },
    { key: 'document', label: 'Documento' },
    { key: 'address', label: 'Dirección' },
    { key: 'appraisal_value', label: 'Avalúo' },
    { key: 'exception', label: 'Error' },
];

const emptyTitle = 'Sin registros para mostrar.';

const emptyMessage = computed(() => {
    if (props.filters.type === 'none') {
        return 'Selecciona un tipo de registro para ver el detalle.';
    }

    return isRunning.value
        ? 'Esta importación aún no tiene registros procesados.'
        : 'Ajusta la búsqueda o el filtro de tipo.';
});
</script>

<template>
    <Layout :title="`Importación #${props.import.id} — ${props.import.readable_type}`">
        <template #actions>
            <ActionButtons create-route="office.treasury.property_data_imports.create" :create-href="propertyDataImportsRoutes.create().url" :back-href="propertyDataImportsRoutes.index().url"></ActionButtons>
        </template>

        <UiPanel>
            <template #title>
                <a :href="downloadFile(props.import.id).url">{{ props.import.filename }}</a>
            </template>
            <template #actions>
                <BackgroundJobStateBadge :state="props.import.status"></BackgroundJobStateBadge>
            </template>
            <UiDetails :items="summaryItems"></UiDetails>
        </UiPanel>

        <UiAlert v-if="props.import.status === 'completed_with_errors'" tone="warning">
            Importación completada con {{ error_count }} {{ error_count === 1 ? 'línea' : 'líneas' }} con error. Revise el detalle.
        </UiAlert>

        <UiAlert v-if="props.import.exception" tone="danger">{{ props.import.exception }}</UiAlert>

        <ResourceFilters id="detail-filters">
            <FilterField
                id="detail-filter-search"
                v-model="search"
                label="Buscar"
                type="search"
                placeholder="Línea, código catastral, propietario, documento o error"
            ></FilterField>
            <UiSelect id="detail-filter-type" v-model="typeFilter" label="Tipo" :options="typeOptions"></UiSelect>
        </ResourceFilters>

        <UiTable
            :columns="columns"
            :rows="details.data"
            :row-tone="(d: Detail) => (d.exception ? 'danger' : undefined)"
            :empty="`${emptyTitle} ${emptyMessage}`"
        >
            <template v-for="key in ['cadastral_code', 'owner_name', 'document', 'address', 'appraisal_value']" #[`cell-${key}`]="{ row }">{{ row[key] ?? '—' }}</template>
            <template #cell-exception="{ row }">{{ row.exception ?? '' }}</template>
        </UiTable>

        <PaginatorLinks v-if="details.data.length > 0" :paginator="details"></PaginatorLinks>
    </Layout>
</template>
