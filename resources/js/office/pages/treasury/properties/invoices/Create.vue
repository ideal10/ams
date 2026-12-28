<script setup lang="ts">
import { ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { UiDetails, UiInput, UiPanel, UiTabs } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import PropertyComponent from '@/office/pages/treasury/properties/pieces/PropertyComponent.vue';
import AssessmentLiquidationTable from '@/office/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { formatDate } from '@/office/formatting';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';
import propertyInvoicesRoutes from '@/routes/office/treasury/properties/invoices';

const page = usePage<{ errors: Record<string, string> }>();

const { assessments, property, lookups } = defineProps<{
    assessments: PropertyTaxAssessment[];
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
    assessment_date: string;
    lookups: PropertyTaxModifierLookups;
}>();

const tab = ref<string>('assessment');

const form = useForm({
    years: assessments.map((a) => a.fiscal_year),
});
</script>

<template>
    <Layout title="Generar Factura Predial">
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.invoices.create" :create-href="propertyInvoicesRoutes.create(property.id!).url" :back-href="propertyInvoicesRoutes.index(property.id!).url" enable-submit @submit="form.post(store(property).url)"></ActionButtons>
        </template>

        <ErrorAlert v-if="form.errors.years" :key="form.errors.years" :message="form.errors.years"></ErrorAlert>

        <UiPanel>
            <UiDetails :items="[
                { label: 'Cédula Catastral', value: property.cadastral_code },
                { label: 'Matrícula Inmobiliaria', value: property.registration_number ?? 'N/A' },
            ]"></UiDetails>
        </UiPanel>

        <UiTabs v-model="tab" :tabs="[{ key: 'assessment', label: 'Liquidación' }, { key: 'property', label: 'Información Predio' }]"></UiTabs>

        <template v-if="tab === 'assessment'">
            <UiPanel>
                <UiInput id="assessment_date" label="Fecha" disabled readonly :model-value="formatDate(assessment_date)"></UiInput>
            </UiPanel>

            <AssessmentLiquidationTable v-model:selected-years="form.years" :assessments :lookups></AssessmentLiquidationTable>
        </template>

        <template v-if="tab === 'property'">
            <PropertyComponent :property :records :owners></PropertyComponent>
        </template>
    </Layout>
</template>
