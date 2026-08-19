<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { download, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxInvoice } from '@/private/types/treasury/PropertyTaxInvoice';

const { property, invoice } = defineProps<{
    property: Property;
    invoice: PropertyTaxInvoice;
}>();
</script>

<template>
    <Layout title="Factura Predial">
        <template #actions>
            <ActionButtons>
                <a :href="download({ property, invoice }).url" class="btn btn-outline-primary btn-sm">
                    Descargar PDF
                </a>
                <button class="btn btn-outline-warning btn-sm ms-2"
                    @click="router.patch(trashedToggle({ property, invoice }).url)">
                    {{ invoice.deleted_at ? 'Restaurar' : 'Anular' }}
                </button>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la Factura</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ invoice.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ invoice.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Total</dt>
                            <dd class="col-sm-7">{{ formatCurrency(invoice.amount) }}</dd>
                            <dt class="col-sm-5">Cargo administrativo</dt>
                            <dd class="col-sm-7">{{ formatCurrency(invoice.administrative_charge) }}</dd>
                            <dt class="col-sm-5">Fecha límite pago</dt>
                            <dd class="col-sm-7">{{ formatDate(invoice.due_date) }}</dd>
                            <dt class="col-sm-5">Fecha de pago</dt>
                            <dd class="col-sm-7">{{ invoice.paid_at ? formatDate(invoice.paid_at) : '—' }}</dd>
                            <dt class="col-sm-5">Generada</dt>
                            <dd class="col-sm-7">{{ formatDate(invoice.created_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <span v-if="invoice.paid_at" class="badge bg-success">Pagada</span>
                                <span v-else-if="invoice.deleted_at" class="badge bg-secondary">Anulada</span>
                                <span v-else class="badge bg-primary">Activa</span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="invoice.assessments?.length" class="card">
            <div class="card-header">Liquidaciones incluidas</div>
            <div v-for="a in invoice.assessments" :key="a.id" class="border-bottom">
                <div class="px-3 pt-3 pb-1 d-flex justify-content-between align-items-center">
                    <strong>Vigencia {{ a.fiscal_year }}</strong>
                    <span class="fw-bold">{{ formatCurrency(a.total) }}</span>
                </div>
                <div v-if="a.details?.length" class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Concepto</th>
                                <th>Valor bruto</th>
                                <th>Valor</th>
                                <th>Dto. incentivo</th>
                                <th>Valor neto</th>
                                <th>Interés</th>
                                <th>Dto. interés</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="d in a.details" :key="d.id">
                                <td>{{ d.type }}</td>
                                <td>{{ formatCurrency(d.gross_value) }}</td>
                                <td>{{ formatCurrency(d.value) }}</td>
                                <td>{{ formatCurrency(d.incentive_discount) }}</td>
                                <td>{{ formatCurrency(d.net_value) }}</td>
                                <td>{{ formatCurrency(d.interest) }}</td>
                                <td>{{ formatCurrency(d.interest_discount) }}</td>
                                <td class="fw-bold">{{ formatCurrency(d.total) }}</td>
                            </tr>
                        </tbody>
                        <tfoot class="table-secondary">
                            <tr>
                                <td colspan="3"><small class="text-muted">Subtotales</small></td>
                                <td>{{ formatCurrency(a.total_incentive_discount) }}</td>
                                <td></td>
                                <td>{{ formatCurrency(a.total_interest) }}</td>
                                <td></td>
                                <td class="fw-bold">{{ formatCurrency(a.total) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </Layout>
</template>
