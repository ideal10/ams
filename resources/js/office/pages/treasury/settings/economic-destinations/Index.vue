<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiStatusToggle, UiTable, type UiColumn } from '@ideal10/stylebook';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, edit, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/EconomicDestinationController';
import type { EconomicDestination } from '@/office/types/treasury/settings/EconomicDestination';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const props = defineProps<{ economicDestinations: LengthAwarePaginator<EconomicDestination> }>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'id', label: 'Id', align: 'center', fit: true },
    { key: 'name', label: 'Nombre' },
    { key: 'status', label: 'Estado', fit: true },
];

function openRow(row: EconomicDestination): void {
    if (can('treasury.economic_destinations.manage')) {
        router.get(edit(row));
    }
}
</script>

<template>
    <Layout title="Destinos Económicos">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.economic_destinations.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="props.economicDestinations.data"
            empty="No hay destinos económicos registrados. Crea un destino económico para clasificar los registros prediales."
            @open="openRow"
        >
            <template #cell-status="{ row }">
                <UiStatusToggle :model-value="!row.is_trashed" disabled></UiStatusToggle>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="economicDestinations"></PaginatorLinks>
    </Layout>
</template>
