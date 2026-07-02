<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxInvoice } from '@/private/types/treasury/PropertyTaxInvoice';
import type { Property } from '@/private/types/treasury/Property';
import { show, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';

type InvoiceWithProperty = PropertyTaxInvoice & { property?: Property };

defineProps<{
    invoices: LengthAwarePaginator<InvoiceWithProperty>;
}>();
</script>

<template>
    <Layout title="Facturas Prediales">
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
                        <span v-if="invoice.paid_at" class="badge bg-success">Pagada</span>
                        <span v-else-if="invoice.deleted_at" class="badge bg-secondary">Anulada</span>
                        <span v-else class="badge bg-primary">Activa</span>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="invoice.property">
                            <button
                                class="btn btn-sm btn-outline-secondary"
                                @click="router.get(show({ property: invoice.property!, invoice }).url)"
                            >Ver</button>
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
