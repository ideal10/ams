<script setup lang="ts">
import { computed } from 'vue';
import { usePoll, useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { formatDate } from '@/private/formatting';
import type { PersuasiveInvoiceGeneration } from '@/private/types/treasury/PersuasiveInvoiceGeneration';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';
import { bundle, downloadBundle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';

const { generation, property_types } = defineProps<{
    generation: PersuasiveInvoiceGeneration;
    property_types: PropertyType[];
}>();

const stateBadge: Record<string, string> = {
    pending: 'bg-secondary',
    processing: 'bg-warning text-dark',
    completed: 'bg-success',
    failed: 'bg-danger',
};

const stateLabel: Record<string, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    failed: 'Error',
};

const progressPercent = computed(() => {
    if (!generation.total_count) {
        return 0;
    }

    return Math.round(((generation.processed_count ?? 0) / generation.total_count) * 100);
});

const reversedLog = computed(() => [...(generation.log_entries ?? [])].reverse());

const downloadUrl = computed(() => route('private.treasury.persuasive_invoice_generations.download', { persuasive_invoice_generation: generation.id }));

const bundleForm = useForm({
    from_consecutive: null as number | null,
    to_consecutive: null as number | null,
});

function requestBundle() {
    bundleForm.post(bundle(generation.id).url);
}

if (generation.state === 'pending' || generation.state === 'processing') {
    usePoll(5000, { only: ['generation'] });
}
</script>

<template>
    <Layout title="Generación Masiva de Facturas">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ generation.name ?? 'Sin nombre' }}</span>
                <span class="badge" :class="stateBadge[generation.state ?? 'pending']">
                    {{ stateLabel[generation.state ?? 'pending'] }}
                </span>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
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

        <div v-if="generation.state === 'completed'" class="alert alert-success d-flex align-items-center justify-content-between">
            <span>Generación completada.</span>
            <a v-if="generation.path" :href="downloadUrl" class="btn btn-sm btn-success ms-3">
                Descargar Excel
            </a>
        </div>

        <div v-if="generation.state === 'failed'" class="alert alert-danger">
            La generación falló o se completó con errores.
        </div>

        <div class="card mt-4">
            <div class="card-header">Documentos de Notificación</div>
            <div class="card-body">
                <form class="row g-2 align-items-end" @submit.prevent="requestBundle">
                    <div class="col-md-3">
                        <label class="form-label">Desde consecutivo (opcional)</label>
                        <input v-model.number="bundleForm.from_consecutive" type="number" class="form-control" min="1">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Hasta consecutivo (opcional)</label>
                        <input v-model.number="bundleForm.to_consecutive" type="number" class="form-control" min="1">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary"
                            :disabled="generation.bundle_state === 'pending' || generation.bundle_state === 'processing'">
                            Generar documentos
                        </button>
                    </div>
                    <div v-if="generation.bundle_state === 'completed'" class="col-md-3">
                        <a :href="downloadBundle([generation.id, 'pdf']).url" class="btn btn-outline-secondary me-2">PDF combinado</a>
                        <a :href="downloadBundle([generation.id, 'zip']).url" class="btn btn-outline-secondary">ZIP</a>
                    </div>
                </form>
                <div v-if="generation.bundle_state === 'processing' || generation.bundle_state === 'pending'" class="text-muted mt-2">
                    Generando documentos…
                </div>
                <div v-if="generation.bundle_state === 'failed'" class="alert alert-danger mt-2">
                    La generación de documentos falló.
                </div>
            </div>
        </div>

        <div v-if="reversedLog.length > 0" class="card mt-3">
            <div class="card-header">Registro de eventos</div>
            <div class="card-body p-0" style="max-height: 300px; overflow-y: auto;">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr v-for="(entry, idx) in reversedLog" :key="idx">
                            <td class="ps-3" style="width: 1%">
                                <span class="badge" :class="entry.type === 'success' ? 'bg-success' : 'bg-danger'">
                                    {{ entry.type === 'success' ? 'OK' : 'Error' }}
                                </span>
                            </td>
                            <td>{{ entry.cadastral_code }}</td>
                            <td>{{ entry.message }}</td>
                            <td class="text-muted text-nowrap pe-3" style="font-size: 0.8em">{{ entry.timestamp }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </Layout>
</template>
