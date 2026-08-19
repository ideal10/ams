<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/EconomicDestinationController';
import type { EconomicDestination } from '@/private/types/treasury/settings/EconomicDestination';

const props = defineProps<{ economicDestination: EconomicDestination }>();

const form = useForm({
    name: props.economicDestination.name,
});
</script>

<template>
    <FormPage :layout="PropertyTax" title="Editar Destino Económico" :form="form" @submit="form.put(update(economicDestination))">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
