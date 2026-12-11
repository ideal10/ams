<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';
import { formatCurrency, formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PersuasiveInvoice } from '@/office/types/treasury/PersuasiveInvoice';
import type { Property } from '@/office/types/treasury/Property';
import persuasiveInvoicesRoutes from '@/routes/office/treasury/persuasive_invoices';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, persuasiveInvoices, manual_generation_enabled } = defineProps<{
    property: Property;
    persuasiveInvoices: LengthAwarePaginator<PersuasiveInvoice>;
    /** Whether the tenant generates persuasive invoices one property at a time. */
    manual_generation_enabled: boolean;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="persuasiveInvoicesRoutes.index().url" :enable-create="manual_generation_enabled && can('treasury.persuasive_invoices.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="persuasiveInvoices"
            empty-title="Sin facturas persuasivas generadas"
            empty-message="Genera una nueva factura persuasiva para este predio."
        >
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th>Valor</th>
                <th>Generada</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id" :class="{ 'table-secondary': invoice.deleted_at }">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(invoice.amount) }}</td>
                    <td>{{ formatDate(invoice.created_at) }}</td>
                    <td>
                        <StatusBadge
                            :label="invoice.deleted_at ? 'Anulada' : 'Activa'"
                            :variant="invoice.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link :href="show({ property, persuasive_invoice: invoice }).url" class="btn btn-sm btn-outline-secondary me-1">
                            Ver
                        </Link>
                        <ConfirmAction
                            permission="treasury.persuasive_invoices.delete"
                            :label="invoice.deleted_at ? 'Restaurar' : 'Anular'"
                            :variant="invoice.deleted_at ? 'primary' : 'danger'"
                            message="¿Confirmar?"
                            @confirm="router.patch(trashedToggle({ property, persuasive_invoice: invoice }).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
