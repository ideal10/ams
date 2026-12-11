<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import PropertyMutationLineEditor from '@/office/components/property/PropertyMutationLineEditor.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyMutationController';
import type { PropertyMutationFormOptions, PropertyMutationLineInput } from '@/office/types/treasury/PropertyMutation';
import propertyMutationsRoutes from '@/routes/office/treasury/property_mutations';

const options = defineProps<PropertyMutationFormOptions>();

const page = usePage<{ errors: Record<string, string> }>();

const form = useForm({
    document: null as File | null,
    lines: [] as PropertyMutationLineInput[],
});
</script>

<template>
    <FormPage create-route="office.treasury.property_mutations.create" :create-href="propertyMutationsRoutes.create().url" :back-href="propertyMutationsRoutes.index().url"
        :layout="PropertyTax"
        title="Nueva Mutación Predial (Cancela / Inscribe)"
        :form="form"
        @submit="form.post(store().url)"
    >
        <div class="alert alert-info small">
            <strong>Cancela</strong> desactiva el registro y los propietarios vigentes de un predio en una vigencia;
            <strong>Inscribe</strong> crea el registro y los propietarios nuevos. Para modificar una vigencia agregue una línea
            de cada tipo para el mismo predio y vigencia.
            Al guardar se crea un <strong>borrador</strong>: nada cambia hasta validarlo y aplicarlo.
        </div>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <ErrorAlert v-if="form.errors.lines" :key="form.errors.lines" :message="form.errors.lines"></ErrorAlert>

        <FormSection>
            <FormField
                id="document"
                label="Documento soporte"
                :error="form.errors.document"
                hint="Resolución IGAC o acto administrativo que autoriza la mutación (PDF o imagen, máx. 10 MB)."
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

        <PropertyMutationLineEditor v-model="form.lines" :options="options" :errors="form.errors" class="mb-3"></PropertyMutationLineEditor>
    </FormPage>
</template>
