<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InterestDiscountController';
import type { PropertyTaxInterestDiscount } from '@/office/types/treasury/settings/PropertyTaxInterestDiscount';
import interestDiscountsRoutes from '@/routes/office/treasury/property_tax_settings/interest_discounts';

const props = defineProps<{ interestDiscount: PropertyTaxInterestDiscount }>();

const form = useForm({
    value: props.interestDiscount.value,
    applies_from_year: props.interestDiscount.applies_from_year,
    applies_to_year: props.interestDiscount.applies_to_year,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.interest_discounts.create" :create-href="interestDiscountsRoutes.create().url" :back-href="interestDiscountsRoutes.index().url" :layout="PropertyTax" title="Editar Descuento de Intereses" :form="form" @submit="form.put(update(interestDiscount).url)">
        <FormSection>
            <FormField id="value" label="Valor (%)" :error="form.errors.value" required>
                <NumberInput id="value" v-model="form.value" :min="0" :max="100" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="applies-from-year" label="Vigencia inicial" :error="form.errors.applies_from_year" required>
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Vigencia final" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
