<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PropertyComponent from '@/private/pages/treasury/properties/pieces/PropertyComponent.vue';
import AssessmentLiquidationTable from '@/private/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { formatDate } from '@/private/formatting';
import type { PropertyTaxModifierLookups } from '@/private/formatting/propertyTaxModifiers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';

const { property, lookups } = defineProps<{
    assessments: LengthAwarePaginator<PropertyTaxAssessment>;
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
    assessment_date: string;
    lookups: PropertyTaxModifierLookups;
}>();

const tab = ref<string>('assessment');
</script>

<template>
    <Layout title="Generar Factura Predial">
        <template #actions>
            <ActionButtons enable-submit @submit="router.post(store(property))"></ActionButtons>
        </template>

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

            <AssessmentLiquidationTable :assessments :lookups></AssessmentLiquidationTable>
        </template>

        <template v-if="tab === 'property'">
            <PropertyComponent :property :records :owners></PropertyComponent>
        </template>
    </Layout>
</template>
