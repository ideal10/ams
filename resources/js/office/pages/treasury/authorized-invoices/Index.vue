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
import { formatDate, formatMainOwner, formatYears } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAuthorizedInvoice } from '@/office/types/treasury/PropertyTaxAuthorizedInvoice';
import { create, show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import PropertyPickerModal from '@/office/components/property/PropertyPickerModal.vue';

defineProps<{
    authorizedInvoices: LengthAwarePaginator<PropertyTaxAuthorizedInvoice>;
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
    { key: 'years', label: 'Vigencias', nowrap: true, format: (value) => formatYears(value) },
    { key: 'amount', label: 'Valor', align: 'right', format: (value) => formatCurrency(value) },
    { key: 'due_date', label: 'Vencimiento', format: (value) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '', fit: true },
];

function openInvoice(row: PropertyTaxAuthorizedInvoice): void {
    if (row.property) {
        router.get(show({ property: row.property, authorized_invoice: row }).url);
    }
}
</script>

<template>
    <Layout title="Facturas Autorizadas">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.authorized_invoices.create')"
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
            :rows="authorizedInvoices.data"
            empty="Sin facturas autorizadas registradas."
            @open="openInvoice"
        >
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.annulled_at ? 'Anulada' : (row.paid_at ? 'Pagada' : 'Activa')"
                    :variant="row.annulled_at ? 'secondary' : (row.paid_at ? 'primary' : 'success')"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <div v-if="row.property" class="flex justify-end gap-1">
                    <UiButton size="sm" label="Ver" @click="openInvoice(row)"></UiButton>
                    <UiButton size="sm" as="a" :href="download({ property: row.property, authorized_invoice: row }).url" label="PDF"></UiButton>
                </div>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="authorizedInvoices"></PaginatorLinks>
    </Layout>
</template>
