<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import type { MassGenerationLogEntry, MassGenerationState } from '@/private/types/treasury/PersuasiveInvoiceGeneration';

type LogFilter = 'none' | 'all' | MassGenerationLogEntry['type'];

const { entries, state } = defineProps<{
    entries: MassGenerationLogEntry[];
    state?: MassGenerationState;
}>();

const logVariant: Record<string, 'success' | 'danger' | 'warning'> = {
    success: 'success',
    skipped: 'warning',
    error: 'danger',
};

const logLabel: Record<string, string> = {
    success: 'OK',
    skipped: 'Omitido',
    error: 'Error',
};

/**
 * Everything while the run is live, nothing once it finished cleanly, and
 * only the errors when it finished with errors or failed.
 */
function defaultFilterFor(generationState?: MassGenerationState): LogFilter {
    switch (generationState) {
        case 'completed':
            return 'none';
        case 'completed_with_errors':
        case 'failed':
            return 'error';
        default:
            return 'all';
    }
}

const typeFilter = ref<LogFilter>(defaultFilterFor(state));
const search = ref<string | undefined>();

// Polling keeps this component mounted while the run finishes, so the
// default view follows the state as it changes.
watch(() => state, (newState) => {
    typeFilter.value = defaultFilterFor(newState);
});

const countByType = computed(() => {
    const counts: Record<MassGenerationLogEntry['type'], number> = { success: 0, skipped: 0, error: 0 };

    for (const entry of entries) {
        counts[entry.type]++;
    }

    return counts;
});

const visibleEntries = computed(() => {
    if (typeFilter.value === 'none') {
        return [];
    }

    const needle = search.value?.trim().toLowerCase();

    return entries
        .filter((entry) => typeFilter.value === 'all' || entry.type === typeFilter.value)
        .filter((entry) => !needle
            || entry.cadastral_code?.toLowerCase().includes(needle)
            || entry.message?.toLowerCase().includes(needle))
        .reverse();
});

const emptyMessage = computed(() => (typeFilter.value === 'none'
    ? 'Selecciona un tipo de registro para ver el detalle.'
    : 'Ajusta la búsqueda o el filtro de tipo.'));
</script>

<style scoped>
.log-timestamp { font-size: 0.8em; }
</style>

<template>
    <div class="card mt-3">
        <div class="card-header">Registro de eventos</div>

        <ResourceFilters id="log-filters">
            <FilterField
                id="log-filter-search"
                v-model="search"
                label="Buscar"
                type="search"
                placeholder="Código catastral o mensaje"
            ></FilterField>
            <div class="col-12 col-sm-auto">
                <label class="field-label" for="log-filter-type">Tipo</label>
                <select id="log-filter-type" v-model="typeFilter" class="form-select form-select-sm">
                    <option value="none">Ninguno</option>
                    <option value="all">Todos ({{ entries.length }})</option>
                    <option value="success">OK ({{ countByType.success }})</option>
                    <option value="skipped">Omitidos ({{ countByType.skipped }})</option>
                    <option value="error">Errores ({{ countByType.error }})</option>
                </select>
            </div>
        </ResourceFilters>

        <div class="card-body p-0">
            <ResourceTable :items="visibleEntries" empty-title="Sin registros para mostrar." :empty-message="emptyMessage">
                <template #headers>
                    <th>Estado</th>
                    <th>Código catastral</th>
                    <th>Mensaje</th>
                    <th>Fecha</th>
                </template>
                <template #rows="{ items }">
                    <tr v-for="(entry, idx) in items" :key="idx">
                        <td class="ps-3" style="width: 1%">
                            <StatusBadge :label="logLabel[entry.type] ?? entry.type" :variant="logVariant[entry.type] ?? 'secondary'"></StatusBadge>
                        </td>
                        <td>{{ entry.cadastral_code }}</td>
                        <td>{{ entry.message }}</td>
                        <td class="text-muted text-nowrap pe-3 log-timestamp">{{ entry.timestamp }}</td>
                    </tr>
                </template>
            </ResourceTable>
        </div>
    </div>
</template>
