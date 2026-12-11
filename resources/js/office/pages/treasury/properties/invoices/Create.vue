<script setup lang="ts">
import { ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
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

const { assessments, property, lookups } = defineProps<{
    assessments: PropertyTaxAssessment[];
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
    assessment_date: string;
    lookups: PropertyTaxModifierLookups;
}>();

const tab = ref<string>('assessment');
const page = usePage<{ errors: Record<string, string> }>();

const form = useForm({
    years: assessments.map((a) => a.fiscal_year),
});
</script>

<template>
    <Layout title="Generar Factura Predial">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.invoices.create" :create-href="propertyInvoicesRoutes.create(property.id!).url" :back-href="propertyInvoicesRoutes.index(property.id!).url" enable-submit @submit="form.post(store(property).url)"></ActionButtons>
        </template>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <ErrorAlert v-if="form.errors.years" :key="form.errors.years" :message="form.errors.years"></ErrorAlert>

        <div class="card-pub mb-3">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="field-label mb-1">Cédula Catastral</label>
                    <div class="fw-medium">{{ property.cadastral_code }}</div>
                </div>
                <div class="col-md-6">
                    <label class="field-label mb-1">Matrícula Inmobiliaria</label>
                    <div class="fw-medium">{{ property.registration_number ?? 'N/A' }}</div>
                </div>
            </div>
        </div>

        <ul class="nav nav-tabs-priv mb-4">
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
            <div class="card-pub">
                <label class="field-label" for="assessment_date">Fecha</label>
                <input class="form-control" type="text" id="assessment_date" disabled readonly
                    :value="formatDate(assessment_date)">
            </div>

            <AssessmentLiquidationTable v-model:selected-years="form.years" :assessments :lookups></AssessmentLiquidationTable>
        </template>

        <template v-if="tab === 'property'">
            <PropertyComponent :property :records :owners></PropertyComponent>
        </template>
    </Layout>
</template>
