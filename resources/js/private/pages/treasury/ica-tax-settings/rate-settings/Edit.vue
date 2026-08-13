<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import IcaTax from '@/private/layouts/IcaTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import SelectInput from '@/private/components/forms/inputs/SelectInput.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/RateSettingController';
import type { ICATaxRateSetting } from '@/private/types/treasury/settings/ICATaxRateSetting';

const props = defineProps<{ rateSetting: ICATaxRateSetting }>();

const rateTypeOptions = [
    { value: 'commercial', label: 'Actividades Comerciales' },
    { value: 'industrial', label: 'Actividades Industriales' },
    { value: 'services', label: 'Actividades de Servicios' },
];

const form = useForm({
    type: props.rateSetting.type,
    value: props.rateSetting.value,
    applies_from_year: props.rateSetting.applies_from_year,
    applies_to_year: props.rateSetting.applies_to_year,
    legacy_concept_code: props.rateSetting.legacy_concept_code,
});
</script>

<template>
    <FormPage :layout="IcaTax" title="Editar Tarifa ICA" :form="form" @submit="form.put(update(rateSetting))">
        <FormSection>
            <FormField id="type" label="Tipo" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="rateTypeOptions"></SelectInput>
            </FormField>
            <FormField id="value" label="Tarifa (por mil)" :error="form.errors.value" required>
                <NumberInput id="value" v-model="form.value" :min="0" :step="0.01"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Vigencia">
            <FormField id="applies-from-year" label="Año inicial" :error="form.errors.applies_from_year" required>
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Año final" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Referencia legada (opcional)">
            <FormField id="legacy-concept-code" label="Código de concepto (financiero)" :error="form.errors.legacy_concept_code">
                <TextInput id="legacy-concept-code" v-model="form.legacy_concept_code"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
