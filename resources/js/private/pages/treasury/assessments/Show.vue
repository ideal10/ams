<script setup lang="ts">
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AssessmentDetailRow from '@/private/pages/treasury/properties/pieces/AssessmentDetailRow.vue';
import { formatCurrency } from '@/private/formatting';
import type { PropertyTaxModifierLookups } from '@/private/formatting/propertyTaxModifiers';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

const { assessment } = defineProps<{
    assessment: PropertyTaxAssessment;
    lookups: PropertyTaxModifierLookups;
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
            <div class="table-pub-wrapper">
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
                                v-for="d in assessment.details"
                                :key="d.id"
                                :detail="d"
                                :lookups="lookups"
                            ></AssessmentDetailRow>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </Layout>
</template>
