<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AssessmentLiquidationTable from '@/office/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
import { download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import accountStatementsRoutes from '@/routes/office/treasury/account_statements';
import propertyAccountStatementsRoutes from '@/routes/office/treasury/properties/account_statements';

const { property, account_statement, lookups } = defineProps<{
    property: Property;
    account_statement: PropertyTaxAccountStatement;
    lookups: PropertyTaxModifierLookups;
}>();
</script>

<template>
    <Layout title="Estado de Cuenta Predial">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.account_statements.create" :create-href="propertyAccountStatementsRoutes.create(property.id!).url" :back-href="propertyAccountStatementsRoutes.index(property.id!).url" :search-href="accountStatementsRoutes.index().url">
                <ActionBarLink external :href="download({ property, account_statement }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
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
