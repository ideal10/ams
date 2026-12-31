<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiInput, UiTabs } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PropertyComponent from '@/office/pages/treasury/properties/pieces/PropertyComponent.vue';
import AssessmentLiquidationTable from '@/office/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import { formatDate } from '@/office/formatting';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { AmountsPreview } from '@/shared/types/AmountsPreview';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';
import propertyAccountStatementsRoutes from '@/routes/office/treasury/properties/account_statements';

const { property, lookups } = defineProps<{
    assessments: PropertyTaxAssessment[];
    preview: AmountsPreview;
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

        <UiTabs
            v-model="tab"
            :tabs="[{ key: 'assessment', label: 'Liquidación' }, { key: 'property', label: 'Información Predio' }]"
        >
            <template #panel-assessment>
                <div class="flex flex-col gap-gap pt-2">
                    <UiInput
                        id="assessment_date"
                        class="max-w-xs"
                        label="Fecha"
                        disabled
                        readonly
                        :model-value="formatDate(assessment_date)"
                    ></UiInput>

                    <AssessmentLiquidationTable :assessments :lookups :preview></AssessmentLiquidationTable>
                </div>
            </template>

            <template #panel-property>
                <div class="pt-2">
                    <PropertyComponent :property :records :owners></PropertyComponent>
                </div>
            </template>
        </UiTabs>
    </Layout>
</template>
