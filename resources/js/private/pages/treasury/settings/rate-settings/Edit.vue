<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import SelectInput from '@/private/components/forms/inputs/SelectInput.vue';
import BooleanInput from '@/private/components/forms/inputs/BooleanInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController';
import type { PropertyTaxRateSetting } from '@/private/types/treasury/settings/PropertyTaxRateSetting';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxRateFilter } from '@/private/types/treasury/settings/PropertyTaxRateFilter';

const props = defineProps<{
    rateSetting: PropertyTaxRateSetting & { statute?: PropertyTaxStatute };
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
    rateFilters: Pick<PropertyTaxRateFilter, 'id' | 'type'>[];
}>();

const rateTypeOptions = [
    { value: 'property', label: 'Predial' },
    { value: 'fire_department', label: 'Bomberos' },
    { value: 'environmental', label: 'Ambiental' },
    { value: 'street_lighting', label: 'Alumbrado Público' },
];

const form = useForm({
    type: props.rateSetting.type,
    value: props.rateSetting.value,
    min_value: props.rateSetting.min_value,
    divisor: props.rateSetting.divisor,
    applies_from_year: props.rateSetting.applies_from_year,
    applies_to_year: props.rateSetting.applies_to_year,
    applies_from_month: props.rateSetting.applies_from_month,
    applies_to_month: props.rateSetting.applies_to_month,
    has_incentive_discount: props.rateSetting.has_incentive_discount,
    has_interest: props.rateSetting.has_interest,
    has_interest_discount: props.rateSetting.has_interest_discount,
    statute_id: props.rateSetting.statute?.id ?? null,
    filter_id: null as number | null,
    parent_rate_id: props.rateSetting.parent?.id ?? null,
});
</script>

<template>
    <FormPage title="Editar Tarifa Predial" :form="form" @submit="form.put(update(rateSetting).url)">
        <FormSection title="Configuración">
            <FormField id="statute-id" label="Estatuto" :error="form.errors.statute_id" required>
                <SelectInput id="statute-id" v-model="form.statute_id" :options="statutes.map(s => ({ value: s.id!, label: s.name }))"></SelectInput>
            </FormField>
            <FormField id="type" label="Tipo" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="rateTypeOptions"></SelectInput>
            </FormField>
            <FormField v-if="rateFilters.length > 0" id="filter-id" label="Filtro (opcional)">
                <SelectInput id="filter-id" v-model="form.filter_id" placeholder="Sin filtro" :options="rateFilters.map(rf => ({ value: rf.id!, label: rf.type }))"></SelectInput>
            </FormField>
        </FormSection>

        <FormSection title="Valores">
            <FormField id="value" label="Valor" :error="form.errors.value" required>
                <NumberInput id="value" v-model="form.value" :min="0" :step="0.000001"></NumberInput>
            </FormField>
            <FormField id="min-value" label="Valor mínimo" :error="form.errors.min_value">
                <NumberInput id="min-value" v-model="form.min_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="divisor" label="Divisor" :error="form.errors.divisor">
                <NumberInput id="divisor" v-model="form.divisor" :min="0"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Vigencia">
            <FormField id="applies-from-year" label="Año inicial" :error="form.errors.applies_from_year" required>
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Año final" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-from-month" label="Mes inicial" :error="form.errors.applies_from_month" required>
                <NumberInput id="applies-from-month" v-model="form.applies_from_month" :min="1" :max="12"></NumberInput>
            </FormField>
            <FormField id="applies-to-month" label="Mes final" :error="form.errors.applies_to_month">
                <NumberInput id="applies-to-month" v-model="form.applies_to_month" :min="1" :max="12"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Opciones">
            <FormField id="has-incentive-discount" label="">
                <BooleanInput id="has-incentive-discount" label="Descuento incentivo" v-model="form.has_incentive_discount"></BooleanInput>
            </FormField>
            <FormField id="has-interest" label="">
                <BooleanInput id="has-interest" label="Aplica interés" v-model="form.has_interest"></BooleanInput>
            </FormField>
            <FormField id="has-interest-discount" label="">
                <BooleanInput id="has-interest-discount" label="Descuento de interés" v-model="form.has_interest_discount"></BooleanInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
