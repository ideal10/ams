<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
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
</script>

<template>
    <Layout title="Facturas Prediales">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="invoicesRoutes.index().url" :enable-create="can('treasury.invoices.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Fecha de Elaboración</th>
                        <th>Total</th>
                        <th>Pague Hasta</th>
                        <th>Estado</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="invoices.data.length === 0">
                        <td colspan="6" class="text-center text-muted">Sin facturas generadas</td>
                    </tr>
                    <tr v-for="invoice in invoices.data" :key="invoice.id"
                        :class="{ 'table-secondary': invoice.deleted_at }">
                        <td>{{ invoice.consecutive }}</td>
                        <td>{{ formatDate(invoice.created_at) }}</td>
                        <td>{{ formatCurrency(invoice.amount) }}</td>
                        <td>{{ formatDate(invoice.due_date) }}</td>
                        <td>
                            <span v-if="invoice.paid_at" class="badge bg-success">Pagada</span>
                            <span v-else-if="invoice.deleted_at" class="badge bg-secondary">Anulada</span>
                            <span v-else class="badge bg-primary">Activa</span>
                        </td>
                        <td class="text-end">
                            <Link :href="show({ property, invoice }).url" class="btn btn-sm btn-outline-secondary me-1">
                                Ver
                            </Link>
                            <button v-if="can('treasury.invoices.delete')" class="btn btn-sm btn-outline-warning"
                                @click="router.patch(trashedToggle({ property, invoice }).url)">
                                {{ invoice.deleted_at ? 'Restaurar' : 'Anular' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <LengthAwarePaginatorLinks :paginator="invoices"></LengthAwarePaginatorLinks>
    </Layout>
</template>
