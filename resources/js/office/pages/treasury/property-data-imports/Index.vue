<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import BackgroundJobStateBadge from '@/office/components/status/BackgroundJobStateBadge.vue';
import type { BackgroundJobState } from '@/office/types/BackgroundJobState';
import { create, show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyDataImportResultController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

interface ImportResult {
    id: number;
    type: string;
    readable_type: string;
    status: BackgroundJobState;
    filename: string;
    finished_at: string | null;
    created_at: string;
}

const { imports } = defineProps<{
    imports: LengthAwarePaginator<ImportResult>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'readable_type', label: 'Tipo' },
    { key: 'filename', label: 'Archivo' },
    { key: 'status', label: 'Estado' },
    { key: 'created_at', label: 'Fecha' },
    { key: 'finished_at', label: 'Finalizado' },
    { key: 'actions', label: '', align: 'right' },
];
</script>

<template>
    <Layout title="Importaciones de Datos Prediales (IGAC)">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.property_data_imports.create')" @create="router.get(create())"></ActionButtons>
        </template>

        <UiTable
            :columns="columns"
            :rows="imports.data"
            empty="Sin importaciones. Crea una nueva importación de datos prediales."
            openable
            @open="(item: ImportResult) => router.get(show(item.id).url)"
        >
            <template #cell-status="{ row }">
                <BackgroundJobStateBadge :state="row.status"></BackgroundJobStateBadge>
            </template>
            <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
            <template #cell-finished_at="{ row }">{{ row.finished_at ? formatDate(row.finished_at) : '—' }}</template>
            <template #cell-actions="{ row }">
                <UiButton size="sm" :href="show(row.id).url">Ver</UiButton>
            </template>
        </UiTable>

        <PaginatorLinks v-if="imports.data.length > 0" :paginator="imports"></PaginatorLinks>
    </Layout>
</template>
