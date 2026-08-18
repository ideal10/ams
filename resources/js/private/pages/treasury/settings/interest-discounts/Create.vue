<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController';

const form = useForm({
    value: null as number | null,
    applies_from_year: null as number | null,
    applies_to_year: null as number | null,
});
</script>

<template>
    <FormPage :layout="PropertyTax" title="Crear Descuento de Intereses" :form="form" @submit="form.post(store())">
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
