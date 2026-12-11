<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PropertyComponent from '@/office/pages/treasury/properties/pieces/PropertyComponent.vue';
import AssessmentLiquidationTable from '@/office/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import { formatDate } from '@/office/formatting';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';
import propertyAccountStatementsRoutes from '@/routes/office/treasury/properties/account_statements';

const { property, lookups } = defineProps<{
    assessments: PropertyTaxAssessment[];
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
    assessment_date: string;
    lookups: PropertyTaxModifierLookups;
}>();

const tab = ref<string>('assessment');
</script>

<template>
    <Layout title="Crear Estado de Cuenta Predial">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.account_statements.create" :create-href="propertyAccountStatementsRoutes.create(property.id!).url" :back-href="propertyAccountStatementsRoutes.index(property.id!).url" enable-submit @submit="router.post(store(property))"></ActionButtons>
        </template>

        <ul class="nav nav-tabs-priv">
            <li class="nav-item">
                <button class="nav-link" :class="{ active: tab === 'assessment' }" @click="tab = 'assessment'">
                    Liquidación
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" :class="{ active: tab === 'property' }" @click="tab = 'property'">
                    Información Predio
                </button>
            </li>
        </ul>

        <template v-if="tab === 'assessment'">
            <div class="card-pub my-3">
                <label class="field-label" for="assessment_date">Fecha</label>
                <input class="form-control" type="text" id="assessment_date" disabled readonly
                    :value="formatDate(assessment_date)">
            </div>

            <AssessmentLiquidationTable :assessments :lookups></AssessmentLiquidationTable>
        </template>

        <template v-if="tab === 'property'">
            <PropertyComponent :property :records :owners></PropertyComponent>
        </template>
    </Layout>
</template>
