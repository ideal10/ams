<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxInvoice } from '@/private/types/treasury/PropertyTaxInvoice';
import type { Property } from '@/private/types/treasury/Property';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';

type InvoiceWithProperty = PropertyTaxInvoice & { property?: Property };

defineProps<{
    invoices: LengthAwarePaginator<InvoiceWithProperty>;
}>();

const subRoutePrefix = 'private.treasury.properties.invoices';
</script>

<template>
    <Layout title="Facturas Prediales">
        <template #actions>
            <ActionButtons
                enable-create
                disable-go-back
                @create="router.get(propertiesIndex({ mergeQuery: { to_route: subRoutePrefix + '.create' }}))"
            ></ActionButtons>
        </template>

        <ResourceTable
            :paginator="invoices"
            empty-title="No hay facturas registradas."
        >
            <template #headers>
                <th>#</th>
                <th>Predio</th>
                <th>Vigencias</th>
                <th>Total</th>
                <th>Vence</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id"
                    :class="{ 'table-secondary': invoice.deleted_at }">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ invoice.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(invoice.amount) }}</td>
                    <td>{{ formatDate(invoice.due_date) }}</td>
                    <td>
                        <StatusBadge
                            v-if="invoice.paid_at"
                            label="Pagada"
                            variant="success"
                        ></StatusBadge>
                        <StatusBadge
                            v-else-if="invoice.deleted_at"
                            label="Anulada"
                            variant="secondary"
                        ></StatusBadge>
                        <StatusBadge v-else label="Activa" variant="primary"></StatusBadge>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="invoice.property">
                            <Link
                                :href="show({ property: invoice.property!, invoice }).url"
                                class="btn btn-sm btn-outline-secondary"
                            >Ver</Link>
                            <a
                                :href="download({ property: invoice.property!, invoice }).url"
                                class="btn btn-sm btn-outline-primary ms-1"
                            >PDF</a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
