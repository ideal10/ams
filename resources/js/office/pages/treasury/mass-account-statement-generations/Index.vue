<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import BackgroundJobStateBadge from '@/office/components/status/BackgroundJobStateBadge.vue';
import { create, show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/MassAccountStatementGenerationController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxMassAccountStatementGeneration } from '@/office/types/treasury/PropertyTaxMassAccountStatementGeneration';

const { generations } = defineProps<{
    generations: LengthAwarePaginator<PropertyTaxMassAccountStatementGeneration>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'name', label: 'Nombre' },
    { key: 'years', label: 'Vigencias' },
    { key: 'state', label: 'Estado' },
    { key: 'created_at', label: 'Creado' },
    { key: 'actions', label: '', align: 'right' },
];
</script>

<template>
    <Layout title="Generación Masiva de Estados de Cuenta">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.mass_account_statement_generations.create')" @create="router.get(create().url)"></ActionButtons>
        </template>

        <UiTable
            :columns="columns"
            :rows="generations.data"
            empty="Sin generaciones. Crea una nueva generación masiva de estados de cuenta."
            openable
            @open="(g: PropertyTaxMassAccountStatementGeneration) => router.get(show(g).url)"
        >
            <template #cell-name="{ row }">{{ row.name ?? '—' }}</template>
            <template #cell-years="{ row }">{{ row.from_year ?? '—' }} – {{ row.to_year ?? '—' }}</template>
            <template #cell-state="{ row }">
                <BackgroundJobStateBadge :state="row.state"></BackgroundJobStateBadge>
            </template>
            <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
            <template #cell-actions="{ row }">
                <UiButton size="sm" :href="show(row).url">Ver</UiButton>
            </template>
        </UiTable>

        <PaginatorLinks v-if="generations.data.length > 0" :paginator="generations"></PaginatorLinks>
    </Layout>
</template>
