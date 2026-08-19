<script setup lang="ts">
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { formatCurrency } from '@/private/formatting';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

const { assessment } = defineProps<{
    assessment: PropertyTaxAssessment;
}>();
</script>

<template>
    <Layout title="Liquidación Predial">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <div class="card">
            <div class="card-header">Liquidación {{ assessment.fiscal_year }}</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Vigencia</dt>
                    <dd class="col-sm-8">{{ assessment.fiscal_year }}</dd>
                    <dt class="col-sm-4">Total intereses</dt>
                    <dd class="col-sm-8">{{ formatCurrency(assessment.total_interest) }}</dd>
                    <dt class="col-sm-4">Dto. incentivo</dt>
                    <dd class="col-sm-8">{{ formatCurrency(assessment.total_incentive_discount) }}</dd>
                    <dt class="col-sm-4">Dto. interés</dt>
                    <dd class="col-sm-8">{{ formatCurrency(assessment.total_interest_discount) }}</dd>
                    <dt class="col-sm-4">Total</dt>
                    <dd class="col-sm-8 fw-bold">{{ formatCurrency(assessment.total) }}</dd>
                </dl>
            </div>
        </div>

        <div v-if="assessment.details?.length" class="card mt-3">
            <div class="card-header">Conceptos</div>
            <div class="table-responsive">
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
                        <tr v-for="d in assessment.details" :key="d.id">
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
                </table>
            </div>
        </div>
    </Layout>
</template>
