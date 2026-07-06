<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController';
import { formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

interface ImportResult {
    id: number;
    type: string;
    readable_type: string;
    status: string;
    filename: string;
    finished_at: string | null;
    created_at: string;
}

const { imports } = defineProps<{
    imports: LengthAwarePaginator<ImportResult>;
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
</script>

<template>
    <Layout title="Importaciones de Datos Prediales (IGAC)">
        <template #actions>
            <ActionButtons enable-create @create="router.get(create().url)"></ActionButtons>
        </template>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Archivo</th>
                        <th>Estado</th>
                        <th>Fecha</th>
                        <th>Finalizado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="imports.data.length === 0">
                        <td colspan="6" class="text-center text-muted">Sin importaciones</td>
                    </tr>
                    <tr v-for="item in imports.data" :key="item.id">
                        <td>{{ item.readable_type }}</td>
                        <td>{{ item.filename }}</td>
                        <td>
                            <span class="badge" :class="statusBadge[item.status ?? 'pending']">
                                {{ statusLabel[item.status ?? 'pending'] }}
                            </span>
                        </td>
                        <td>{{ formatDate(item.created_at) }}</td>
                        <td>{{ item.finished_at ? formatDate(item.finished_at) : '—' }}</td>
                        <td class="text-end">
                            <button class="btn btn-sm btn-outline-secondary" @click="router.get(show(item.id).url)">
                                Ver
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <LengthAwarePaginatorLinks :paginator="imports"></LengthAwarePaginatorLinks>
    </Layout>
</template>
