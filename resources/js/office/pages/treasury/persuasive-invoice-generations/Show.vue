<script setup lang="ts">
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { computed, ref, watch } from 'vue';
import { router, usePoll } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiPanel, UiProgress, UiSummary } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Modal from '@/shared/components/Modal.vue';
import MassGenerationLogTable from '@/office/components/tables/MassGenerationLogTable.vue';
import BackgroundJobStateBadge from '@/office/components/status/BackgroundJobStateBadge.vue';
import { formatDate } from '@/office/formatting';
import type { PersuasiveInvoiceGeneration } from '@/office/types/treasury/PersuasiveInvoiceGeneration';
import type { PropertyType } from '@/office/types/treasury/settings/PropertyType';
import { downloadBundle, downloadXlsx, destroy, generateDocuments, index, regenerate } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';
import persuasiveInvoiceGenerationsRoutes from '@/routes/office/treasury/persuasive_invoice_generations';

const { generation, property_types, mass_generation_enabled } = defineProps<{
    generation: PersuasiveInvoiceGeneration;
    property_types: PropertyType[];
    /** Whether the tenant generates persuasive invoices in mass generation runs. */
    mass_generation_enabled: boolean;
}>();

const isGenerating = computed(() => generation.state === 'pending' || generation.state === 'processing');
const isRenderingDocuments = computed(() => generation.documents_state === 'pending' || generation.documents_state === 'processing');
const isRunning = computed(() => isGenerating.value || isRenderingDocuments.value);
const hasFinished = computed(() => generation.state === 'completed' || generation.state === 'completed_with_errors');
const invoiceCount = computed(() => generation.persuasive_invoices_count ?? 0);
const canGenerateDocuments = computed(() => hasFinished.value && !isRenderingDocuments.value && invoiceCount.value > 0);
const hasDocuments = computed(() => generation.documents_state === 'completed' || generation.documents_state === 'completed_with_errors');
// Every invoice is rendered; the job is now merging them into the combined PDF and ZIP.
const isBundlingDocuments = computed(
    () => generation.documents_state === 'processing' && invoiceCount.value > 0 && (generation.documents_processed_count ?? 0) >= invoiceCount.value,
);
const errorCount = computed(() => (generation.log_entries ?? []).filter((entry) => entry.type === 'error').length);

const { start: startPolling, stop: stopPolling } = usePoll(5000, { only: ['generation'] }, { autoStart: isRunning.value });

watch(isRunning, (running) => {
    if (running) {
        startPolling();
    } else {
        stopPolling();
    }
});

const summaryItems = computed(() => [
    { label: 'Consecutivo inicial', value: String(generation.from_consecutive ?? 1) },
    { label: 'Vigencias', value: `${generation.from_year ?? '—'} – ${generation.to_year ?? '—'}` },
    { label: 'Deuda mínima', value: String(generation.minimum_debt ?? '—') },
    { label: 'Deuda máxima', value: String(generation.maximum_debt ?? '—') },
    { label: 'Tipos de predio', value: property_types.length === 0 ? 'Todos' : property_types.map((pt) => pt.code).join(', ') },
    { label: 'Creado', value: formatDate(generation.created_at) },
]);

function startDocuments() {
    router.post(generateDocuments(generation).url);
}

const canRegenerate = computed(() => !isRunning.value);
const regenerateLabel = computed(() => (generation.state === 'failed' ? 'Reintentar' : 'Regenerar'));
const confirmingRegenerate = ref(false);

function confirmRegenerate() {
    confirmingRegenerate.value = false;
    router.post(regenerate(generation).url);
}

const { can } = usePermissions();
</script>

<template>
    <Layout title="Generación de Facturas Persuasivas">
        <template #actions>
            <ActionButtons create-route="office.treasury.persuasive_invoice_generations.create" :create-href="mass_generation_enabled ? persuasiveInvoiceGenerationsRoutes.create().url : undefined" :back-href="persuasiveInvoiceGenerationsRoutes.index().url"
                :enable-delete="generation.state !== 'processing' && generation.documents_state !== 'processing' && can('treasury.persuasive_invoice_generations.delete')"
                @delete="router.delete(destroy(generation).url, { onSuccess: () => router.get(index().url) })"
            >
                <ActionBarButton
                    v-if="mass_generation_enabled && canRegenerate && can('treasury.persuasive_invoice_generations.regenerate')"
                    :label="regenerateLabel"
                    icon="refresh"
                    @click="confirmingRegenerate = true"
                ></ActionBarButton>
            </ActionButtons>
        </template>

        <Modal v-model="confirmingRegenerate" :title="`Confirmar ${regenerateLabel.toLowerCase()}`">
            <p>
                Esta acción eliminará las facturas persuasivas y archivos generados en este lote y lo volverá a
                procesar desde cero. ¿Desea continuar?
            </p>

            <template #footer>
                <UiButton size="sm" @click="confirmingRegenerate = false">Cancelar</UiButton>
                <UiButton size="sm" variant="primary" @click="confirmRegenerate">{{ regenerateLabel }}</UiButton>
            </template>
        </Modal>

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

        <UiAlert v-if="generation.state === 'completed'" tone="success">
            Generación completada.
        </UiAlert>

        <UiAlert v-if="generation.state === 'completed_with_errors'" tone="warning">
            Generación completada con {{ errorCount }} {{ errorCount === 1 ? 'error' : 'errores' }}. Revise el registro de eventos.
        </UiAlert>

        <UiAlert v-if="generation.state === 'failed'" tone="danger">
            La generación falló antes de terminar.
        </UiAlert>

        <UiAlert v-if="generation.documents_state === 'pending'" tone="info">
            PDFs en cola. Esta página se actualizará automáticamente.
        </UiAlert>

        <UiProgress
            v-if="generation.documents_state === 'processing'"
            :value="generation.documents_processed_count ?? 0"
            :max="invoiceCount"
            :label="isBundlingDocuments ? 'Uniendo PDFs en el archivo combinado y el ZIP...' : 'Generando PDFs...'"
            show-value
            tone="warning"
        ></UiProgress>

        <UiAlert v-if="generation.documents_state === 'completed_with_errors'" tone="warning">
            PDFs generados con errores. Revise el registro de eventos.
        </UiAlert>

        <UiAlert v-if="generation.documents_state === 'failed'" tone="danger">
            La generación de los PDFs falló{{ generation.documents_exception ? `: ${generation.documents_exception}` : '.' }}
        </UiAlert>

        <div v-if="generation.folder || canGenerateDocuments" class="flex flex-wrap gap-2">
            <UiButton
                v-if="mass_generation_enabled && canGenerateDocuments && can('treasury.persuasive_invoice_generations.create')"
                size="sm"
                variant="primary"
                @click="startDocuments"
            >
                {{ generation.documents_state === 'failed' ? 'Reintentar PDFs' : hasDocuments ? 'Volver a generar PDFs' : 'Generar PDFs' }}
            </UiButton>
            <template v-if="hasDocuments">
                <UiButton size="sm" as="a" :href="downloadBundle([generation.id, 'pdf']).url">PDF combinado</UiButton>
                <UiButton size="sm" as="a" :href="downloadBundle([generation.id, 'zip']).url">ZIP</UiButton>
            </template>
            <UiButton v-if="generation.folder" size="sm" as="a" :href="downloadXlsx(generation.id).url">XLSX</UiButton>
        </div>

        <MassGenerationLogTable
            v-if="(generation.log_entries ?? []).length > 0"
            :entries="generation.log_entries ?? []"
            :state="generation.state"
        ></MassGenerationLogTable>
    </Layout>
</template>
