<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AssessmentLiquidationTable from '@/private/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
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

        <AssessmentLiquidationTable
            v-if="account_statement.assessments?.length"
            :assessments="account_statement.assessments"
            :lookups
            :selectable="false"
        ></AssessmentLiquidationTable>
    </Layout>
</template>
