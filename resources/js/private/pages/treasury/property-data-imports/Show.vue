<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { file as downloadFile } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController';
import { formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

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

const props = defineProps<{
    import: {
        id: number;
        readable_type: string;
        status: string;
        filename: string;
        exception: string | null;
        finished_at: string | null;
        created_at: string;
    };
    details: LengthAwarePaginator<Detail>;
    error_count: number;
}>();

const statusBadge: Record<string, string> = {
    pending: 'bg-secondary',
    processing: 'bg-warning text-dark',
    completed: 'bg-success',
    failed: 'bg-danger',
};

const statusLabel: Record<string, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    failed: 'Error',
};

if (props.import.status === 'pending' || props.import.status === 'processing') {
    usePoll(4000, { only: ['import', 'details', 'error_count'] });
}
</script>

<template>
    <Layout :title="`Importación #${props.import.id} — ${props.import.readable_type}`">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <a :href="downloadFile(props.import.id).url">{{ props.import.filename }}</a>
                </span>
                <span class="badge" :class="statusBadge[props.import.status ?? 'pending']">
                    {{ statusLabel[props.import.status ?? 'pending'] }}
                </span>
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

        <div v-if="props.import.exception" class="alert alert-danger">{{ props.import.exception }}</div>

        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
                <thead>
                    <tr>
                        <th>Línea</th>
                        <th>Código Catastral</th>
                        <th>Propietario</th>
                        <th>Documento</th>
                        <th>Dirección</th>
                        <th>Avalúo</th>
                        <th>Error</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="details.data.length === 0">
                        <td colspan="7" class="text-center text-muted">Sin registros</td>
                    </tr>
                    <tr v-for="d in details.data" :key="d.id" :class="{ 'table-danger': d.exception }">
                        <td>{{ d.line }}</td>
                        <td>{{ d.cadastral_code ?? '—' }}</td>
                        <td>{{ d.owner_name ?? '—' }}</td>
                        <td>{{ d.document ?? '—' }}</td>
                        <td>{{ d.address ?? '—' }}</td>
                        <td>{{ d.appraisal_value ?? '—' }}</td>
                        <td>{{ d.exception ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <LengthAwarePaginatorLinks :paginator="details"></LengthAwarePaginatorLinks>
    </Layout>
</template>
