<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { computed, ref } from 'vue';
import { router, usePoll } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Modal from '@/shared/components/Modal.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatDate } from '@/private/formatting';
import type { PersuasiveInvoiceGeneration } from '@/private/types/treasury/PersuasiveInvoiceGeneration';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';
import { downloadBundle, downloadXlsx, destroy, index, regenerate } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';

const { generation, property_types } = defineProps<{
    generation: PersuasiveInvoiceGeneration;
    property_types: PropertyType[];
}>();

const stateVariant: Record<string, 'success' | 'danger' | 'warning' | 'secondary' | 'primary'> = {
    pending: 'secondary',
    processing: 'warning',
    completed: 'success',
    failed: 'danger',
};

const stateLabel: Record<string, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    failed: 'Error',
};

const logVariant: Record<string, 'success' | 'danger' | 'warning' | 'secondary' | 'primary'> = {
    success: 'success',
    skipped: 'warning',
    error: 'danger',
};

const logLabel: Record<string, string> = {
    success: 'OK',
    skipped: 'Omitido',
    error: 'Error',
};

const progressPercent = computed(() => {
    if (!generation.total_count) {
        return 0;
    }

    return Math.round(((generation.processed_count ?? 0) / generation.total_count) * 100);
});

const reversedLog = computed(() => [...(generation.log_entries ?? [])].reverse());

if (generation.state === 'pending' || generation.state === 'processing') {
    usePoll(5000, { only: ['generation'] });
}

const canRegenerate = computed(() => generation.state === 'completed' || generation.state === 'failed');
const regenerateLabel = computed(() => (generation.state === 'failed' ? 'Reintentar' : 'Regenerar'));
const confirmingRegenerate = ref(false);

function confirmRegenerate() {
    confirmingRegenerate.value = false;
    router.post(regenerate(generation).url);
}

const { can } = usePermissions();
</script>

<style scoped>
.log-timestamp { font-size: 0.8em; }
</style>

<template>
    <Layout title="Generación de Facturas Persuasivas">
        <template #actions>
            <ActionButtons
                :enable-delete="generation.state !== 'processing' && can('treasury.persuasive_invoice_generations.delete')"
                @delete="router.delete(destroy(generation).url, { onSuccess: () => router.get(index().url) })"
            >
                <button v-if="canRegenerate && can('treasury.persuasive_invoice_generations.regenerate')" class="btn btn-action" @click="confirmingRegenerate = true">
                    <span>{{ regenerateLabel }}</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M480-160q-134 0-227-93t-93-227q0-134 93-227t227-93q69 0 132 28.5T720-690v-110h80v280H520v-80h168q-32-56-87.5-88T480-720q-100 0-170 70t-70 170q0 100 70 170t170 70q77 0 139-44t87-116h84q-28 106-114 173t-196 67Z"></path></svg>
                </button>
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
                <StatusBadge :label="stateLabel[generation.state ?? 'pending']" :variant="stateVariant[generation.state ?? 'pending']"></StatusBadge>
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

        <div v-if="generation.state === 'failed'" class="alert alert-danger">
            La generación falló o se completó con errores.
        </div>

        <div v-if="generation.folder" class="d-flex gap-2 mb-3">
            <a :href="downloadBundle([generation.id, 'pdf']).url" class="btn btn-sm btn-outline-success">
                PDF combinado
            </a>
            <a :href="downloadBundle([generation.id, 'zip']).url" class="btn btn-sm btn-outline-success">
                ZIP
            </a>
            <a :href="downloadXlsx(generation.id).url" class="btn btn-sm btn-outline-success">
                XLSX
            </a>
        </div>

        <div v-if="reversedLog.length > 0" class="card mt-3">
            <div class="card-header">Registro de eventos</div>
            <div class="card-body p-0">
                <ResourceTable :items="reversedLog">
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
    </Layout>
</template>
