<script setup lang="ts">
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { computed, ref, watch } from 'vue';
import { router, usePoll } from '@inertiajs/vue3';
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

const progressPercent = computed(() => {
    if (!generation.total_count) {
        return 0;
    }

    return Math.round(((generation.processed_count ?? 0) / generation.total_count) * 100);
});

const isGenerating = computed(() => generation.state === 'pending' || generation.state === 'processing');
const isRenderingDocuments = computed(() => generation.documents_state === 'pending' || generation.documents_state === 'processing');
const isRunning = computed(() => isGenerating.value || isRenderingDocuments.value);
const hasFinished = computed(() => generation.state === 'completed' || generation.state === 'completed_with_errors');
const invoiceCount = computed(() => generation.persuasive_invoices_count ?? 0);
const canGenerateDocuments = computed(() => hasFinished.value && !isRenderingDocuments.value && invoiceCount.value > 0);
const hasDocuments = computed(() => generation.documents_state === 'completed' || generation.documents_state === 'completed_with_errors');
const documentsProgressPercent = computed(() => {
    if (!invoiceCount.value) {
        return 0;
    }

    return Math.round(((generation.documents_processed_count ?? 0) / invoiceCount.value) * 100);
});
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
                    icon="bi-arrow-repeat"
                    @click="confirmingRegenerate = true"
                ></ActionBarButton>
            </ActionButtons>
        </template>

        <Modal v-model="confirmingRegenerate" :title="`Confirmar ${regenerateLabel.toLowerCase()}`">
            <p class="mb-0">
                Esta acción eliminará las facturas persuasivas y archivos generados en este lote y lo volverá a
                procesar desde cero. ¿Desea continuar?
            </p>

            <template #footer>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="confirmingRegenerate = false">Cancelar</button>
                <button type="button" class="btn btn-sm btn-primary" @click="confirmRegenerate">{{ regenerateLabel }}</button>
            </template>
        </Modal>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ generation.name ?? 'Sin nombre' }}</span>
                <BackgroundJobStateBadge :state="generation.state"></BackgroundJobStateBadge>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Consecutivo inicial</dt>
                    <dd class="col-sm-8">{{ generation.from_consecutive ?? 1 }}</dd>
                    <dt class="col-sm-4">Vigencias</dt>
                    <dd class="col-sm-8">{{ generation.from_year ?? '—' }} – {{ generation.to_year ?? '—' }}</dd>
                    <dt class="col-sm-4">Deuda mínima</dt>
                    <dd class="col-sm-8">{{ generation.minimum_debt ?? '—' }}</dd>
                    <dt class="col-sm-4">Deuda máxima</dt>
                    <dd class="col-sm-8">{{ generation.maximum_debt ?? '—' }}</dd>
                    <dt class="col-sm-4">Tipos de predio</dt>
                    <dd class="col-sm-8">
                        <span v-if="property_types.length === 0">Todos</span>
                        <span v-else>{{ property_types.map(pt => pt.code).join(', ') }}</span>
                    </dd>
                    <dt class="col-sm-4">Creado</dt>
                    <dd class="col-sm-8">{{ formatDate(generation.created_at) }}</dd>
                </dl>
            </div>
        </div>

        <div v-if="generation.state === 'processing' && (generation.total_count ?? 0) > 0" class="mb-3">
            <div class="d-flex justify-content-between mb-1">
                <small class="text-muted">Procesando...</small>
                <small class="text-muted">{{ generation.processed_count }} / {{ generation.total_count }}</small>
            </div>
            <div class="progress">
                <div
                    class="progress-bar progress-bar-striped progress-bar-animated"
                    role="progressbar"
                    :style="{ width: progressPercent + '%' }"
                    :aria-valuenow="generation.processed_count"
                    :aria-valuemin="0"
                    :aria-valuemax="generation.total_count"
                >
                    {{ progressPercent }}%
                </div>
            </div>
        </div>

        <div v-if="generation.state === 'processing' && !generation.total_count" class="alert alert-warning">
            Procesando... Esta página se actualizará automáticamente.
        </div>

        <div v-if="generation.state === 'completed'" class="alert alert-success">
            Generación completada.
        </div>

        <div v-if="generation.state === 'completed_with_errors'" class="alert alert-warning">
            Generación completada con {{ errorCount }} {{ errorCount === 1 ? 'error' : 'errores' }}. Revise el registro de eventos.
        </div>

        <div v-if="generation.state === 'failed'" class="alert alert-danger">
            La generación falló antes de terminar.
        </div>

        <div v-if="generation.documents_state === 'pending'" class="alert alert-secondary">
            PDFs en cola. Esta página se actualizará automáticamente.
        </div>

        <div v-if="generation.documents_state === 'processing'" class="mb-3">
            <div class="d-flex justify-content-between mb-1">
                <small class="text-muted">{{ isBundlingDocuments ? 'Uniendo PDFs en el archivo combinado y el ZIP...' : 'Generando PDFs...' }}</small>
                <small class="text-muted">{{ generation.documents_processed_count }} / {{ invoiceCount }}</small>
            </div>
            <div class="progress">
                <div
                    class="progress-bar progress-bar-striped progress-bar-animated"
                    role="progressbar"
                    :style="{ width: documentsProgressPercent + '%' }"
                    :aria-valuenow="generation.documents_processed_count"
                    :aria-valuemin="0"
                    :aria-valuemax="invoiceCount"
                >
                    {{ documentsProgressPercent }}%
                </div>
            </div>
        </div>

        <div v-if="generation.documents_state === 'completed_with_errors'" class="alert alert-warning">
            PDFs generados con errores. Revise el registro de eventos.
        </div>

        <div v-if="generation.documents_state === 'failed'" class="alert alert-danger">
            La generación de los PDFs falló{{ generation.documents_exception ? `: ${generation.documents_exception}` : '.' }}
        </div>

        <div v-if="generation.folder || canGenerateDocuments" class="d-flex gap-2 mb-3">
            <button
                v-if="mass_generation_enabled && canGenerateDocuments && can('treasury.persuasive_invoice_generations.create')"
                type="button"
                class="btn btn-sm btn-primary"
                @click="startDocuments"
            >
                {{ generation.documents_state === 'failed' ? 'Reintentar PDFs' : hasDocuments ? 'Volver a generar PDFs' : 'Generar PDFs' }}
            </button>
            <template v-if="hasDocuments">
                <a :href="downloadBundle([generation.id, 'pdf']).url" class="btn btn-sm btn-outline-success">
                    PDF combinado
                </a>
                <a :href="downloadBundle([generation.id, 'zip']).url" class="btn btn-sm btn-outline-success">
                    ZIP
                </a>
            </template>
            <a v-if="generation.folder" :href="downloadXlsx(generation.id).url" class="btn btn-sm btn-outline-success">
                XLSX
            </a>
        </div>

        <MassGenerationLogTable
            v-if="(generation.log_entries ?? []).length > 0"
            :entries="generation.log_entries ?? []"
            :state="generation.state"
        ></MassGenerationLogTable>
    </Layout>
</template>
