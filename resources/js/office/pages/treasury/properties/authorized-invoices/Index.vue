<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAuthorizedInvoice } from '@/office/types/treasury/PropertyTaxAuthorizedInvoice';
import type { Property } from '@/office/types/treasury/Property';
import authorizedInvoicesRoutes from '@/routes/office/treasury/authorized_invoices';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, authorizedInvoices } = defineProps<{
    property: Property;
    authorizedInvoices: LengthAwarePaginator<PropertyTaxAuthorizedInvoice>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'years', label: 'Vigencias', format: (value: Array<number> | undefined) => value?.join(', ') ?? '' },
    { key: 'amount', label: 'Valor', format: 'money' },
    { key: 'due_date', label: 'Vencimiento', format: (value: string | null) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '' },
];
</script>

<template>
    <Layout title="Facturas Autorizadas">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="authorizedInvoicesRoutes.index().url" :enable-create="can('treasury.authorized_invoices.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <UiTable
            fill
            :columns="columns"
            :rows="authorizedInvoices.data.map((invoice) => ({ ...invoice, amount: Number(invoice.amount) }))"
            empty="Sin facturas autorizadas. Genera una nueva factura autorizada para este predio."
        >
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.deleted_at ? 'Anulada' : (row.paid_at ? 'Pagada' : 'Activa')"
                    :variant="row.deleted_at ? 'secondary' : (row.paid_at ? 'primary' : 'success')"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <UiButton size="sm" label="Ver" :href="show({ property, authorized_invoice: row }).url"></UiButton>
                    <ConfirmAction
                        permission="treasury.authorized_invoices.delete"
                        :label="row.deleted_at ? 'Restaurar' : 'Anular'"
                        :variant="row.deleted_at ? 'primary' : 'danger'"
                        message="¿Confirmar?"
                        @confirm="router.patch(trashedToggle({ property, authorized_invoice: row }).url)"
                    ></ConfirmAction>
                </div>
            </template>
        </UiTable>

        <LengthAwarePaginatorLinks v-if="authorizedInvoices.data.length > 0" :paginator="authorizedInvoices"></LengthAwarePaginatorLinks>
    </Layout>
</template>
