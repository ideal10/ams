<script setup lang="ts">
import { ref } from 'vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { formatDate, formatCurrency, formatMainOwner } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxInvoice } from '@/office/types/treasury/PropertyTaxInvoice';
import type { Property } from '@/office/types/treasury/Property';
import { create, show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import PropertyPickerModal from '@/office/components/property/PropertyPickerModal.vue';

type InvoiceWithProperty = PropertyTaxInvoice & { property?: Property };

defineProps<{
    invoices: LengthAwarePaginator<InvoiceWithProperty>;
}>();

const { state } = useTableState();

const pickingProperty = ref(false);

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#', fit: true },
    { key: 'created_at', label: 'Fecha de Elaboración', format: (value) => formatDate(value) },
    { key: 'cadastral_code', label: 'Código Catastro', format: (_, row) => row.property?.cadastral_code ?? '—' },
    { key: 'owner', label: 'Contribuyente', format: (_, row) => formatMainOwner(row.property?.latest_main_owner) },
    { key: 'address', label: 'Dirección', format: (_, row) => row.property?.latest_record?.address ?? '—' },
    { key: 'amount', label: 'Total', align: 'right', format: (value) => formatCurrency(value) },
    { key: 'due_date', label: 'Pague Hasta', format: (value) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: 'Acción', fit: true },
];

function openInvoice(row: InvoiceWithProperty): void {
    if (row.property) {
        router.get(show({ property: row.property, invoice: row }).url);
    }
}
</script>

<template>
    <Layout title="Facturas Prediales">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.invoices.create')"
                @create="pickingProperty = true"
            ></ActionButtons>
            <PropertyPickerModal v-model="pickingProperty" :target-url="(property) => create(property.id).url"></PropertyPickerModal>
        </template>

        <ResourceFilters>
            <FilterField
                id="filter-search"
                v-model="state.search"
                label="Buscar"
                type="search"
                placeholder="Consecutivo, código catastral, contribuyente, documento o dirección"
            ></FilterField>
        </ResourceFilters>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="invoices.data"
            empty="No hay facturas registradas."
            @open="openInvoice"
        >
            <template #cell-status="{ row }">
                <StatusBadge v-if="row.paid_at" label="Pagada" variant="success"></StatusBadge>
                <StatusBadge v-else-if="row.annulled_at" label="Anulada" variant="secondary"></StatusBadge>
                <StatusBadge v-else label="Activa" variant="primary"></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <div v-if="row.property" class="flex justify-end gap-1">
                    <UiButton size="sm" label="Ver" @click="openInvoice(row)"></UiButton>
                    <UiButton size="sm" as="a" :href="download({ property: row.property, invoice: row }).url" label="PDF"></UiButton>
                </div>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="invoices"></PaginatorLinks>
    </Layout>
</template>
