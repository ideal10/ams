<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import BooleanInput from '@/office/components/forms/inputs/BooleanInput.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/StatuteController';
import type { PropertyTaxStatute } from '@/office/types/treasury/settings/PropertyTaxStatute';
import statutesRoutes from '@/routes/office/treasury/property_tax_settings/statutes';

const props = defineProps<{ statute: PropertyTaxStatute }>();

const form = useForm({
    name: props.statute.name,
    applies_from_year: props.statute.applies_from_year,
    applies_to_year: props.statute.applies_to_year,
    applies_from_month: props.statute.applies_from_month,
    applies_to_month: props.statute.applies_to_month,
    administrative_charge: props.statute.administrative_charge,
    has_incentive_discount_on_debt: props.statute.has_incentive_discount_on_debt,
    applies_backlog: props.statute.applies_backlog,
    interest_start_year: props.statute.interest_start_year,
    interest_start_month: props.statute.interest_start_month,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.statutes.create" :create-href="statutesRoutes.create().url" :back-href="statutesRoutes.index().url" :layout="PropertyTax" title="Editar Estatuto Predial" :form="form" @submit="form.put(update(statute).url)">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name" :error="form.errors.name"></TextInput>
            </FormField>
            <FormField id="administrative-charge" label="Cargo Administrativo" :error="form.errors.administrative_charge">
                <NumberInput id="administrative-charge" v-model="form.administrative_charge" :min="0" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="applies-backlog" label="">
                <BooleanInput id="applies-backlog" label="Aplica Rezago" v-model="form.applies_backlog"></BooleanInput>
            </FormField>
        </FormSection>

        <FormSection title="Vigencia">
            <FormField id="applies-from-year" label="Año inicial" :error="form.errors.applies_from_year">
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Año final" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-from-month" label="Mes inicial" :error="form.errors.applies_from_month">
                <NumberInput id="applies-from-month" v-model="form.applies_from_month" :min="1" :max="12"></NumberInput>
            </FormField>
            <FormField id="applies-to-month" label="Mes final" :error="form.errors.applies_to_month">
                <NumberInput id="applies-to-month" v-model="form.applies_to_month" :min="1" :max="12"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Intereses">
            <FormField id="interest-start-year" label="Inicio interés (año)" :error="form.errors.interest_start_year">
                <NumberInput id="interest-start-year" v-model="form.interest_start_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="interest-start-month" label="Inicio interés (mes)" :error="form.errors.interest_start_month">
                <NumberInput id="interest-start-month" v-model="form.interest_start_month" :min="1" :max="12"></NumberInput>
            </FormField>
            <FormField id="has-incentive-discount" label="">
                <BooleanInput id="has-incentive-discount" label="Descuento incentivo en deuda" v-model="form.has_incentive_discount_on_debt"></BooleanInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
