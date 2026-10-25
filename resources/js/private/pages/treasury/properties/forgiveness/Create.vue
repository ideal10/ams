<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import ErrorAlert from '@/private/components/state/ErrorAlert.vue';
import OutstandingYearsSelector from '@/private/components/property/OutstandingYearsSelector.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import type { Property } from '@/private/types/treasury/Property';
import type { OutstandingYear } from '@/private/types/treasury/OutstandingYear';

const { property, outstandingYears } = defineProps<{
    property: Property;
    outstandingYears: OutstandingYear[];
    calculationError: string | null;
}>();

const page = usePage<{ errors: Record<string, string> }>();

const form = useForm({
    years: outstandingYears.filter((year) => year.prescribed).map((year) => year.fiscal_year),
    document: null as File | null,
});

</script>

<template>
    <FormPage
        :layout="PropertyTax"
        title="Registrar Prescripción"
        :form="form"
        :submit-disabled="form.years.length === 0"
        @submit="form.post(store(property).url)"
    >
        <div class="alert alert-info">
            <strong>Prescripción de deuda predial para el predio {{ property.cadastral_code }}</strong>
            <p class="mb-0 small">
                Solo se pueden prescribir las vigencias que cumplen los cinco años del artículo 817 del Estatuto
                Tributario. El monto se calcula con la liquidación vigente de cada año.
            </p>
        </div>

        <ErrorAlert v-if="calculationError" :message="calculationError" :dismissible="false"></ErrorAlert>
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <ErrorAlert v-if="form.errors.years" :key="form.errors.years" :message="form.errors.years"></ErrorAlert>

        <div v-if="outstandingYears.length === 0 && !calculationError" class="alert alert-secondary">
            El predio no tiene vigencias con deuda pendiente.
        </div>

        <OutstandingYearsSelector v-else v-model="form.years" :years="outstandingYears" require-prescription class="mb-3"></OutstandingYearsSelector>

        <FormSection>
            <FormField
                id="document"
                label="Documento soporte"
                :error="form.errors.document"
                hint="Resolución o acto administrativo que autoriza la prescripción (PDF o imagen, máx. 10 MB)."
                required
            >
                <input
                    id="document"
                    type="file"
                    class="form-control form-control-sm"
                    :class="{ 'is-invalid': form.errors.document }"
                    accept=".pdf,.jpg,.jpeg,.png"
                    @input="form.document = ($event.target as HTMLInputElement).files?.[0] ?? null"
                >
            </FormField>
        </FormSection>
    </FormPage>
</template>
