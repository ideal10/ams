<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController';
import type { PropertyTaxIncentiveDiscount } from '@/office/types/treasury/settings/PropertyTaxIncentiveDiscount';
import incentiveDiscountsRoutes from '@/routes/office/treasury/property_tax_settings/incentive_discounts';

const props = defineProps<{ incentiveDiscount: PropertyTaxIncentiveDiscount }>();

const form = useForm({
    value: props.incentiveDiscount.value,
    applies_from_year: props.incentiveDiscount.applies_from_year,
    applies_to_year: props.incentiveDiscount.applies_to_year,
    applies_from_month: props.incentiveDiscount.applies_from_month,
    applies_to_month: props.incentiveDiscount.applies_to_month,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.incentive_discounts.create" :create-href="incentiveDiscountsRoutes.create().url" :back-href="incentiveDiscountsRoutes.index().url" :layout="PropertyTax" title="Editar Descuento Incentivo" :form="form" @submit="form.put(update(incentiveDiscount).url)">
        <FormSection>
            <FormField id="value" label="Valor (%)" :error="form.errors.value" required>
                <NumberInput id="value" v-model="form.value" :min="0" :max="100" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="applies-from-year" label="Vigencia inicial (año)" :error="form.errors.applies_from_year" required>
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Vigencia final (año)" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-from-month" label="Mes desde" :error="form.errors.applies_from_month" required>
                <NumberInput id="applies-from-month" v-model="form.applies_from_month" :min="1" :max="12"></NumberInput>
            </FormField>
            <FormField id="applies-to-month" label="Mes hasta" :error="form.errors.applies_to_month" required>
                <NumberInput id="applies-to-month" v-model="form.applies_to_month" :min="1" :max="12"></NumberInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
