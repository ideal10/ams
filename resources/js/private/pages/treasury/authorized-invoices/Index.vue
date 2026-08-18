<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatDate } from '@/private/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAuthorizedInvoice } from '@/private/types/treasury/PropertyTaxAuthorizedInvoice';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';

defineProps<{
    authorizedInvoices: LengthAwarePaginator<PropertyTaxAuthorizedInvoice>;
}>();

const subRoutePrefix = 'private.treasury.properties.authorized_invoices';
</script>

<template>
    <Layout title="Facturas Autorizadas">
        <template #actions>
            <ActionButtons
                enable-create
                disable-go-back
                @create="router.get(propertiesIndex({ mergeQuery: { to_route: subRoutePrefix + '.create' }}))"
            ></ActionButtons>
        </template>

        <ResourceTable
            :paginator="authorizedInvoices"
            empty-title="Sin facturas autorizadas registradas."
        >
            <template #headers>
                <th>#</th>
                <th>Predio</th>
                <th>Vigencias</th>
                <th>Valor</th>
                <th>Vencimiento</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id" :class="{ 'table-secondary': invoice.deleted_at }">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ invoice.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(invoice.amount) }}</td>
                    <td>{{ formatDate(invoice.due_date) }}</td>
                    <td>
                        <StatusBadge
                            :label="invoice.deleted_at ? 'Anulada' : (invoice.paid_at ? 'Pagada' : 'Activa')"
                            :variant="invoice.deleted_at ? 'secondary' : (invoice.paid_at ? 'primary' : 'success')"
                        ></StatusBadge>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="invoice.property">
                            <Link :href="show({ property: invoice.property!, authorized_invoice: invoice }).url" class="btn btn-sm btn-outline-secondary">
                                Ver
                            </Link>
                            <a :href="download({ property: invoice.property!, authorized_invoice: invoice }).url" class="btn btn-sm btn-outline-primary ms-1">
                                PDF
                            </a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
