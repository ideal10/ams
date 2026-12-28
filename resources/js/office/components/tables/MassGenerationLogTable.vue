<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { UiPanel, UiSelect } from '@ideal10/stylebook';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import type { MassGenerationLogEntry, MassGenerationState } from '@/office/types/treasury/PersuasiveInvoiceGeneration';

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

const typeOptions = computed(() => [
    { value: 'none', label: 'Ninguno' },
    { value: 'all', label: `Todos (${entries.length})` },
    { value: 'success', label: `OK (${countByType.value.success})` },
    { value: 'skipped', label: `Omitidos (${countByType.value.skipped})` },
    { value: 'error', label: `Errores (${countByType.value.error})` },
]);
</script>

<template>
    <UiPanel title="Registro de eventos" flush>
        <ResourceFilters id="log-filters">
            <FilterField
                id="log-filter-search"
                v-model="search"
                label="Buscar"
                type="search"
                placeholder="Código catastral o mensaje"
            ></FilterField>
            <UiSelect id="log-filter-type" v-model="typeFilter" label="Tipo" :options="typeOptions" class="w-full sm:w-56"></UiSelect>
        </ResourceFilters>

        <ResourceTable :items="visibleEntries" empty-title="Sin registros para mostrar." :empty-message="emptyMessage">
            <template #headers>
                <th>Estado</th>
                <th>Código catastral</th>
                <th>Mensaje</th>
                <th>Fecha</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="(entry, idx) in items" :key="idx">
                    <td class="w-px">
                        <StatusBadge :label="logLabel[entry.type] ?? entry.type" :variant="logVariant[entry.type] ?? 'secondary'"></StatusBadge>
                    </td>
                    <td>{{ entry.cadastral_code }}</td>
                    <td>{{ entry.message }}</td>
                    <td class="text-caption whitespace-nowrap text-muted">{{ entry.timestamp }}</td>
                </tr>
            </template>
        </ResourceTable>
    </UiPanel>
</template>
