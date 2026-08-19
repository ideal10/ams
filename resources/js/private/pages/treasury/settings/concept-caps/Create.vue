<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import SelectInput from '@/private/components/forms/inputs/SelectInput.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ConceptCapController';

const props = defineProps<{
    typeLabels: Record<string, string>;
}>();

const typeOptions = Object.entries(props.typeLabels).map(([value, label]) => ({ value, label }));

const form = useForm({
    type: null as string | null,
    percentage: null as number | null,
    priority: 100,
});
</script>

<template>
    <FormPage :layout="PropertyTax" title="Crear Tope de Tarifa" :form="form" @submit="form.post(store())">
        <FormSection>
            <FormField id="type" label="Tipo de tope" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="typeOptions"></SelectInput>
            </FormField>
            <FormField id="percentage" label="Porcentaje (%)" :error="form.errors.percentage" required>
                <NumberInput id="percentage" v-model="form.percentage" :min="0" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="priority" label="Prioridad" :error="form.errors.priority" required>
                <NumberInput id="priority" v-model="form.priority" :min="1"></NumberInput>
                <p class="small text-muted mt-1 mb-0">Número menor = mayor prioridad. Los topes se aplican de menor a mayor prioridad.</p>
            </FormField>
        </FormSection>
    </FormPage>
</template>
