<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxAccountStatement } from '@/private/types/treasury/PropertyTaxAccountStatement';

const { property, account_statement } = defineProps<{
    property: Property;
    account_statement: PropertyTaxAccountStatement;
}>();
</script>

<template>
    <Layout title="Estado de Cuenta Predial">
        <template #actions>
            <ActionButtons>
                <a :href="download({ property, account_statement }).url" class="btn btn-outline-primary btn-sm">
                    Descargar PDF
                </a>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos del Estado de Cuenta</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ account_statement.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ account_statement.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Cargo administrativo</dt>
                            <dd class="col-sm-7">{{ formatCurrency(account_statement.administrative_charge) }}</dd>
                            <dt class="col-sm-5">Válido hasta</dt>
                            <dd class="col-sm-7">{{ formatDate(account_statement.valid_before) }}</dd>
                            <dt class="col-sm-5">Generado</dt>
                            <dd class="col-sm-7">{{ formatDate(account_statement.created_at) }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="account_statement.assessments?.length" class="card">
            <div class="card-header">Liquidaciones incluidas</div>
            <div v-for="a in account_statement.assessments" :key="a.id" class="border-bottom">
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
