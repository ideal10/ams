<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import PropertyMutationLineEditor from '@/office/components/property/PropertyMutationLineEditor.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyMutationController';
import type { PropertyMutationFormOptions, PropertyMutationLine } from '@/office/types/treasury/PropertyMutation';
import propertyMutationsRoutes from '@/routes/office/treasury/property_mutations';

const props = defineProps<PropertyMutationFormOptions & {
    mutation: { id: string; consecutive: number; document_filename: string | null };
    lines: PropertyMutationLine[];
}>();

const page = usePage<{ errors: Record<string, string> }>();

// Files cannot be sent with PUT, so the update is a POST spoofing the method.
const form = useForm({
    _method: 'put',
    document: null as File | null,
    lines: props.lines.map(({ id: _id, position: _position, operation_label: _label, property_id: _property, ...line }) => line),
});
</script>

<template>
    <FormPage create-route="office.treasury.property_mutations.create" :create-href="propertyMutationsRoutes.create().url" :back-href="propertyMutationsRoutes.show(mutation.id!).url"
        :layout="PropertyTax"
        :title="`Editar Borrador de Mutación #${mutation.consecutive}`"
        :form="form"
        @submit="form.post(update(mutation).url)"
    >
        <div class="alert alert-warning small">
            Guardar cambios descarta la validación anterior; vuelva a validar antes de aplicar.
        </div>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <ErrorAlert v-if="form.errors.lines" :key="form.errors.lines" :message="form.errors.lines"></ErrorAlert>

        <FormSection>
            <FormField
                id="document"
                label="Reemplazar documento soporte"
                :error="form.errors.document"
                :hint="`Actual: ${mutation.document_filename ?? '—'}. Déjelo vacío para conservarlo.`"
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

        <PropertyMutationLineEditor
            v-model="form.lines"
            :options="{ operations, idTypes, propertyTypes, economicDestinations }"
            :errors="form.errors"
            class="mb-3"
        ></PropertyMutationLineEditor>
    </FormPage>
</template>
