<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import OutstandingYearsSelector from '@/office/components/property/OutstandingYearsSelector.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import type { Property } from '@/office/types/treasury/Property';
import type { OutstandingYear } from '@/office/types/treasury/OutstandingYear';
import propertyForgivenessRoutes from '@/routes/office/treasury/properties/forgiveness';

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
    <FormPage create-route="office.treasury.properties.forgiveness.create" :create-href="propertyForgivenessRoutes.create(property.id!).url" :back-href="propertyForgivenessRoutes.index(property.id!).url"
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
