<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { UiAlert, UiFileInput } from '@ideal10/stylebook';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import OutstandingYearsSelector from '@/office/components/property/OutstandingYearsSelector.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import type { Property } from '@/office/types/treasury/Property';
import type { OutstandingYear } from '@/office/types/treasury/OutstandingYear';
import propertyForgivenessRoutes from '@/routes/office/treasury/properties/forgiveness';

const page = usePage<{ errors: Record<string, string> }>();

const { property, outstandingYears } = defineProps<{
    property: Property;
    outstandingYears: OutstandingYear[];
    calculationError: string | null;
}>();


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
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <UiAlert tone="info">
            <strong>Prescripción de deuda predial para el predio {{ property.cadastral_code }}</strong>
            <p class="text-note">
                Solo se pueden prescribir las vigencias que cumplen los cinco años del artículo 817 del Estatuto
                Tributario. El monto se calcula con la liquidación vigente de cada año.
            </p>
        </UiAlert>

        <ErrorAlert v-if="calculationError" :message="calculationError" :dismissible="false"></ErrorAlert>
        <ErrorAlert v-if="form.errors.years" :key="form.errors.years" :message="form.errors.years"></ErrorAlert>

        <UiAlert v-if="outstandingYears.length === 0 && !calculationError" tone="info">
            El predio no tiene vigencias con deuda pendiente.
        </UiAlert>

        <OutstandingYearsSelector v-else v-model="form.years" :years="outstandingYears" require-prescription></OutstandingYearsSelector>

        <FormSection>
            <UiFileInput
                v-model="form.document"
                label="Documento soporte"
                :error="form.errors.document"
                hint="Resolución o acto administrativo que autoriza la prescripción (PDF o imagen, máx. 10 MB)."
                required
                accept=".pdf,.jpg,.jpeg,.png"
                :max-size="10 * 1024 * 1024"
            ></UiFileInput>
        </FormSection>
    </FormPage>
</template>
