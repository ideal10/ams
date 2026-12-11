<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import { formatDate } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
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
</script>

<template>
    <Layout title="Facturas Autorizadas">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="authorizedInvoicesRoutes.index().url" :enable-create="can('treasury.authorized_invoices.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="authorizedInvoices"
            empty-title="Sin facturas autorizadas"
            empty-message="Genera una nueva factura autorizada para este predio."
        >
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th>Valor</th>
                <th>Vencimiento</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id" :class="{ 'table-secondary': invoice.deleted_at }">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(invoice.amount) }}</td>
                    <td>{{ formatDate(invoice.due_date) }}</td>
                    <td>
                        <StatusBadge
                            :label="invoice.deleted_at ? 'Anulada' : (invoice.paid_at ? 'Pagada' : 'Activa')"
                            :variant="invoice.deleted_at ? 'secondary' : (invoice.paid_at ? 'primary' : 'success')"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link :href="show({ property, authorized_invoice: invoice }).url" class="btn btn-sm btn-outline-secondary me-1">
                            Ver
                        </Link>
                        <ConfirmAction
                            permission="treasury.authorized_invoices.delete"
                            :label="invoice.deleted_at ? 'Restaurar' : 'Anular'"
                            :variant="invoice.deleted_at ? 'primary' : 'danger'"
                            message="¿Confirmar?"
                            @confirm="router.patch(trashedToggle({ property, authorized_invoice: invoice }).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
