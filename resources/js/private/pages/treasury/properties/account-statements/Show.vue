<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AssessmentDetailRow from '@/private/pages/treasury/properties/pieces/AssessmentDetailRow.vue';
import { download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { PropertyTaxModifierLookups } from '@/private/formatting/propertyTaxModifiers';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxAccountStatement } from '@/private/types/treasury/PropertyTaxAccountStatement';

const { property, account_statement, lookups } = defineProps<{
    property: Property;
    account_statement: PropertyTaxAccountStatement;
    lookups: PropertyTaxModifierLookups;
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
                <div v-if="a.details?.length" class="table-pub-wrapper">
                    <div class="table-responsive">
                        <table class="table table-pub table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Concepto</th>
                                    <th class="text-end">Valor</th>
                                    <th class="text-end">Interés</th>
                                    <th class="text-end">Dto. interés</th>
                                    <th class="text-end">Dto. incentivo</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <AssessmentDetailRow
                                    v-for="d in a.details"
                                    :key="d.id"
                                    :detail="d"
                                    :lookups="lookups"
                                ></AssessmentDetailRow>
                            </tbody>
                            <tfoot class="table-secondary">
                                <tr>
                                    <td colspan="2"><small class="text-muted">Subtotales</small></td>
                                    <td class="text-end">{{ formatCurrency(a.total_interest) }}</td>
                                    <td class="text-end">{{ formatCurrency(a.total_interest_discount) }}</td>
                                    <td class="text-end">{{ formatCurrency(a.total_incentive_discount) }}</td>
                                    <td class="text-end fw-bold">{{ formatCurrency(a.total) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </Layout>
</template>
