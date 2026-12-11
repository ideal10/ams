<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, usePoll } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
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

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <a :href="downloadFile(props.import.id).url">{{ props.import.filename }}</a>
                </span>
                <BackgroundJobStateBadge :state="props.import.status"></BackgroundJobStateBadge>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Tipo</dt>
                    <dd class="col-sm-8">{{ props.import.readable_type }}</dd>
                    <dt class="col-sm-4">Errores</dt>
                    <dd class="col-sm-8">{{ error_count }}</dd>
                    <dt class="col-sm-4">Creado</dt>
                    <dd class="col-sm-8">{{ formatDate(props.import.created_at) }}</dd>
                    <dt class="col-sm-4">Finalizado</dt>
                    <dd class="col-sm-8">{{ props.import.finished_at ? formatDate(props.import.finished_at) : '—' }}</dd>
                </dl>
            </div>
        </div>

        <div v-if="props.import.status === 'completed_with_errors'" class="alert alert-warning">
            Importación completada con {{ error_count }} {{ error_count === 1 ? 'línea' : 'líneas' }} con error. Revise el detalle.
        </div>

        <div v-if="props.import.exception" class="alert alert-danger">{{ props.import.exception }}</div>

        <ResourceFilters id="detail-filters">
            <FilterField
                id="detail-filter-search"
                v-model="search"
                label="Buscar"
                type="search"
                placeholder="Línea, código catastral, propietario, documento o error"
            ></FilterField>
            <div class="col-12 col-sm-auto">
                <label class="field-label" for="detail-filter-type">Tipo</label>
                <select id="detail-filter-type" v-model="typeFilter" class="form-select form-select-sm">
                    <option value="none">Ninguno</option>
                    <option value="all">Todos ({{ detail_counts.all }})</option>
                    <option value="ok">OK ({{ detail_counts.ok }})</option>
                    <option value="error">Errores ({{ detail_counts.error }})</option>
                </select>
            </div>
        </ResourceFilters>

        <ResourceTable
            :paginator="details"
            empty-title="Sin registros para mostrar."
            :empty-message="emptyMessage"
        >
            <template #headers>
                <th>Línea</th>
                <th>Código Catastral</th>
                <th>Propietario</th>
                <th>Documento</th>
                <th>Dirección</th>
                <th>Avalúo</th>
                <th>Error</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="d in items" :key="d.id" :class="{ 'table-danger': d.exception }">
                    <td>{{ d.line }}</td>
                    <td>{{ d.cadastral_code ?? '—' }}</td>
                    <td>{{ d.owner_name ?? '—' }}</td>
                    <td>{{ d.document ?? '—' }}</td>
                    <td>{{ d.address ?? '—' }}</td>
                    <td>{{ d.appraisal_value ?? '—' }}</td>
                    <td>{{ d.exception ?? '' }}</td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
