<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/InterestRateController';

const form = useForm({
    applies_in_year: null as number | null,
    applies_in_month: null as number | null,
    late_rate: null as number | null,
    current_rate: null as number | null,
});
</script>

<template>
    <FormPage title="Crear Tasa de Interés" :form="form" @submit="form.post(store().url)">
        <FormSection>
            <FormField id="applies-in-year" label="Año" :error="form.errors.applies_in_year" required>
                <NumberInput id="applies-in-year" v-model="form.applies_in_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-in-month" label="Mes" :error="form.errors.applies_in_month" required>
                <NumberInput id="applies-in-month" v-model="form.applies_in_month" :min="1" :max="12"></NumberInput>
            </FormField>
            <FormField id="late-rate" label="Porcentaje moratorio" :error="form.errors.late_rate" required>
                <NumberInput id="late-rate" v-model="form.late_rate" :min="0" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="current-rate" label="Porcentaje corriente" :error="form.errors.current_rate" required>
                <NumberInput id="current-rate" v-model="form.current_rate" :min="0" :step="0.01"></NumberInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
