<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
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

const statusVariant: Record<string, 'secondary' | 'warning' | 'success' | 'danger'> = {
    pending: 'secondary',
    processing: 'warning',
    completed: 'success',
    failed: 'danger',
};

const statusLabel: Record<string, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    failed: 'Error',
};

const { can } = usePermissions();
</script>

<template>
    <Layout title="Importaciones de Datos Prediales (IGAC)">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.property_data_imports.create')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="imports"
            empty-title="Sin importaciones"
            empty-message="Crea una nueva importación de datos prediales."
        >
            <template #headers>
                <th>Tipo</th>
                <th>Archivo</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th>Finalizado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="item in items" :key="item.id">
                    <td>{{ item.readable_type }}</td>
                    <td>{{ item.filename }}</td>
                    <td>
                        <StatusBadge
                            :label="statusLabel[item.status ?? 'pending']"
                            :variant="statusVariant[item.status ?? 'pending']"
                        ></StatusBadge>
                    </td>
                    <td>{{ formatDate(item.created_at) }}</td>
                    <td>{{ item.finished_at ? formatDate(item.finished_at) : '—' }}</td>
                    <td class="text-end">
                        <Link :href="show(item.id).url" class="btn btn-sm btn-outline-secondary">
                            Ver
                        </Link>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
