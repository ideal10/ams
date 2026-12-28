<script setup lang="ts">
import { computed, watch } from 'vue';
import { usePoll } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiPanel, UiProgress, UiSummary } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import MassGenerationLogTable from '@/office/components/tables/MassGenerationLogTable.vue';
import BackgroundJobStateBadge from '@/office/components/status/BackgroundJobStateBadge.vue';
import { formatDate } from '@/office/formatting';
import type { PropertyTaxMassAccountStatementGeneration } from '@/office/types/treasury/PropertyTaxMassAccountStatementGeneration';
import type { PropertyType } from '@/office/types/treasury/settings/PropertyType';
import { download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/MassAccountStatementGenerationController';

const { generation, property_types } = defineProps<{
    generation: PropertyTaxMassAccountStatementGeneration;
    property_types: PropertyType[];
}>();

const isRunning = computed(() => generation.state === 'pending' || generation.state === 'processing');
const isFinished = computed(() => generation.state === 'completed' || generation.state === 'completed_with_errors');
const errorCount = computed(() => (generation.log_entries ?? []).filter((entry) => entry.type === 'error').length);

const { stop: stopPolling } = usePoll(5000, { only: ['generation'] }, { autoStart: isRunning.value });

const summaryItems = computed(() => [
    { label: 'Vigencias', value: `${generation.from_year ?? '—'} – ${generation.to_year ?? '—'}` },
    { label: 'Deuda mínima', value: String(generation.minimum_debt ?? '—') },
    { label: 'Deuda máxima', value: String(generation.maximum_debt ?? '—') },
    { label: 'Tipos de predio', value: property_types.length === 0 ? 'Todos' : property_types.map((pt) => pt.code).join(', ') },
    { label: 'Creado', value: formatDate(generation.created_at) },
]);

watch(isRunning, (running) => {
    if (!running) {
        stopPolling();
    }
});
</script>

<template>
    <Layout title="Generación Masiva de Estados de Cuenta">
        <UiPanel :title="generation.name ?? 'Sin nombre'">
            <template #actions>
                <BackgroundJobStateBadge :state="generation.state"></BackgroundJobStateBadge>
            </template>
            <UiSummary :items="summaryItems"></UiSummary>
        </UiPanel>

        <UiProgress
            v-if="generation.state === 'processing' && (generation.total_count ?? 0) > 0"
            :value="generation.processed_count ?? 0"
            :max="generation.total_count ?? 0"
            label="Procesando..."
            show-value
            tone="warning"
        ></UiProgress>

        <UiAlert v-if="generation.state === 'processing' && !generation.total_count" tone="warning">
            Procesando... Esta página se actualizará automáticamente.
        </UiAlert>

        <UiAlert v-if="isFinished" :tone="generation.state === 'completed' ? 'success' : 'warning'">
            <span v-if="generation.state === 'completed'">Generación completada.</span>
            <span v-else>Generación completada con {{ errorCount }} {{ errorCount === 1 ? 'error' : 'errores' }}. Revise el registro de eventos.</span>
            <template v-if="generation.path" #actions>
                <UiButton size="sm" variant="primary" as="a" :href="download(generation.id).url">Descargar Excel</UiButton>
            </template>
        </UiAlert>

        <UiAlert v-if="generation.state === 'failed'" tone="danger">
            La generación falló antes de terminar.
        </UiAlert>

        <MassGenerationLogTable
            v-if="(generation.log_entries ?? []).length > 0"
            :entries="generation.log_entries ?? []"
            :state="generation.state"
        ></MassGenerationLogTable>
    </Layout>
</template>
