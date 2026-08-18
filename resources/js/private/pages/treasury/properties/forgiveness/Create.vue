<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import type { Property } from '@/private/types/treasury/Property';

const { property } = defineProps<{
    property: Property;
}>();

const form = useForm({
    years: '' as string,
    reason: '',
    resolution_number: '',
    amount: null as number | null,
    document: null as File | null,
});

function submit() {
    form.transform((data) => ({
        ...data,
        years: data.years
            .split(',')
            .map((year: string) => year.trim())
            .filter((year: string) => year !== '')
            .map(Number),
    })).post(store(property).url);
}
</script>

<template>
    <FormPage :layout="PropertyTax" title="Registrar Condonación" :form="form" @submit="submit">
        <div class="alert alert-info">
            <strong>Registrar condonación de deuda predial para el predio {{ property.cadastral_code }}</strong>
        </div>

        <FormSection>
            <FormField id="years" label="Vigencias (separadas por coma)" :error="form.errors.years">
                <TextInput id="years" v-model="form.years" placeholder="2023, 2024"></TextInput>
            </FormField>

            <FormField id="amount" label="Monto condonado" :error="form.errors.amount">
                <input id="amount" type="number" step="0.01" class="form-control form-control-sm"
                    :class="{ 'is-invalid': form.errors.amount }" v-model.number="form.amount">
            </FormField>

            <FormField id="resolution_number" label="Número de resolución" :error="form.errors.resolution_number">
                <TextInput id="resolution_number" v-model="form.resolution_number"></TextInput>
            </FormField>

            <FormField id="reason" label="Motivo" :error="form.errors.reason" :span="3">
                <textarea id="reason" class="form-control" :class="{ 'is-invalid': form.errors.reason }"
                    v-model="form.reason"></textarea>
            </FormField>

            <FormField
                id="document"
                label="Documento soporte (obligatorio)"
                :error="form.errors.document"
                hint="Resolución u otro documento que soporte la condonación (PDF o imagen, máx. 10 MB)."
            >
                <input id="document" type="file" class="form-control form-control-sm"
                    :class="{ 'is-invalid': form.errors.document }"
                    @input="form.document = ($event.target as HTMLInputElement).files?.[0] ?? null">
            </FormField>
        </FormSection>
    </FormPage>
</template>
