<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxInvoice } from '@/office/types/treasury/PropertyTaxInvoice';
import type { Property } from '@/office/types/treasury/Property';
import invoicesRoutes from '@/routes/office/treasury/invoices';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, invoices } = defineProps<{
    property: Property;
    invoices: LengthAwarePaginator<PropertyTaxInvoice>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'created_at', label: 'Fecha de Elaboración', format: (value: string) => formatDate(value) },
    { key: 'amount', label: 'Total', align: 'right', format: (value: number | string) => formatCurrency(Number(value)) },
    { key: 'due_date', label: 'Pague Hasta', format: (value: string) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: 'Acción', align: 'right', fit: true },
];
</script>

<template>
    <Layout title="Facturas Prediales">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="invoicesRoutes.index().url" :enable-create="can('treasury.invoices.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <UiTable :columns="columns" :rows="invoices.data" empty="Sin facturas generadas">
            <template #cell-status="{ row }">
                <StatusBadge v-if="row.paid_at" label="Pagada" variant="success"></StatusBadge>
                <StatusBadge v-else-if="row.deleted_at" label="Anulada"></StatusBadge>
                <StatusBadge v-else label="Activa" variant="primary"></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <UiButton size="sm" :href="show({ property, invoice: row }).url" label="Ver"></UiButton>
                    <UiButton
                        v-if="can('treasury.invoices.delete')"
                        size="sm"
                        variant="danger-outline"
                        :label="row.deleted_at ? 'Restaurar' : 'Anular'"
                        @click="router.patch(trashedToggle({ property, invoice: row }).url)"
                    ></UiButton>
                </div>
            </template>
        </UiTable>

        <LengthAwarePaginatorLinks :paginator="invoices"></LengthAwarePaginatorLinks>
    </Layout>
</template>
