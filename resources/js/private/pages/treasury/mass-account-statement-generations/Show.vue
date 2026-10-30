<script setup lang="ts">
import { computed, watch } from 'vue';
import { usePoll } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import MassGenerationLogTable from '@/private/components/tables/MassGenerationLogTable.vue';
import BackgroundJobStateBadge from '@/private/components/status/BackgroundJobStateBadge.vue';
import { formatDate } from '@/private/formatting';
import type { PropertyTaxMassAccountStatementGeneration } from '@/private/types/treasury/PropertyTaxMassAccountStatementGeneration';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';
import { download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/MassAccountStatementGenerationController';

const { generation, property_types } = defineProps<{
    generation: PropertyTaxMassAccountStatementGeneration;
    property_types: PropertyType[];
}>();

const progressPercent = computed(() => {
    if (!generation.total_count) {
        return 0;
    }

    return Math.round(((generation.processed_count ?? 0) / generation.total_count) * 100);
});

const isRunning = computed(() => generation.state === 'pending' || generation.state === 'processing');
const isFinished = computed(() => generation.state === 'completed' || generation.state === 'completed_with_errors');
const errorCount = computed(() => (generation.log_entries ?? []).filter((entry) => entry.type === 'error').length);

const { stop: stopPolling } = usePoll(5000, { only: ['generation'] }, { autoStart: isRunning.value });

watch(isRunning, (running) => {
    if (!running) {
        stopPolling();
    }
});
</script>

<template>
    <Layout title="Generación Masiva de Estados de Cuenta">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ generation.name ?? 'Sin nombre' }}</span>
                <BackgroundJobStateBadge :state="generation.state"></BackgroundJobStateBadge>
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

        <div
            v-if="isFinished"
            :class="['alert', generation.state === 'completed' ? 'alert-success' : 'alert-warning', 'd-flex align-items-center justify-content-between']"
        >
            <span v-if="generation.state === 'completed'">Generación completada.</span>
            <span v-else>Generación completada con {{ errorCount }} {{ errorCount === 1 ? 'error' : 'errores' }}. Revise el registro de eventos.</span>
            <a v-if="generation.path" :href="download(generation.id).url" class="btn btn-sm btn-success ms-3">
                Descargar Excel
            </a>
        </div>

        <div v-if="generation.state === 'failed'" class="alert alert-danger">
            La generación falló antes de terminar.
        </div>

        <MassGenerationLogTable
            v-if="(generation.log_entries ?? []).length > 0"
            :entries="generation.log_entries ?? []"
            :state="generation.state"
        ></MassGenerationLogTable>
    </Layout>
</template>
