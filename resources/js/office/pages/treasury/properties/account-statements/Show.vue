<script setup lang="ts">
import { UiPanel } from '@ideal10/stylebook';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AssessmentLiquidationTable from '@/office/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
import { download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { YearSummary } from '@/shared/types/AmountsPreview';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import accountStatementsRoutes from '@/routes/office/treasury/account_statements';
import propertyAccountStatementsRoutes from '@/routes/office/treasury/properties/account_statements';

const { property, account_statement, lookups } = defineProps<{
    property: Property;
    account_statement: PropertyTaxAccountStatement;
    yearRows: Record<number, YearSummary>;
    lookups: PropertyTaxModifierLookups;
}>();
</script>

<template>
    <Layout title="Estado de Cuenta Predial">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.account_statements.create" :create-href="propertyAccountStatementsRoutes.create(property.id!).url" :back-href="propertyAccountStatementsRoutes.index(property.id!).url" :search-href="accountStatementsRoutes.index().url">
                <ActionBarLink external :href="download({ property, account_statement }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
            </ActionButtons>
        </template>

        <UiPanel title="Datos del Estado de Cuenta" class="md:w-1/2">
            <dl class="m-0 grid grid-cols-[1fr_1.4fr] gap-x-gap gap-y-1">
                <dt class="text-muted">Consecutivo</dt>
                <dd class="m-0">{{ account_statement.consecutive }}</dd>
                <dt class="text-muted">Vigencias</dt>
                <dd class="m-0">{{ account_statement.years?.join(', ') }}</dd>
                <dt class="text-muted">Cargo administrativo</dt>
                <dd class="m-0">{{ formatCurrency(account_statement.administrative_charge) }}</dd>
                <dt class="text-muted">Válido hasta</dt>
                <dd class="m-0">{{ formatDate(account_statement.valid_before) }}</dd>
                <dt class="text-muted">Generado</dt>
                <dd class="m-0">{{ formatDate(account_statement.created_at) }}</dd>
            </dl>
        </UiPanel>

        <AssessmentLiquidationTable
            v-if="account_statement.assessments?.length"
            :assessments="account_statement.assessments"
            :lookups
            :year-rows="yearRows"
        ></AssessmentLiquidationTable>
    </Layout>
</template>
