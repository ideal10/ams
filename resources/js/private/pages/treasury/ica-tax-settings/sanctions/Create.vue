<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import IcaTax from '@/private/layouts/IcaTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/SanctionController';

const form = useForm({
    name: null as string | null,
    rate: null as number | null,
    legacy_sanction_id: null as string | null,
});
</script>

<template>
    <FormPage :layout="IcaTax" title="Crear Sanción ICA" :form="form" @submit="form.post(store())">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name"></TextInput>
            </FormField>
            <FormField id="rate" label="Tarifa (%)" :error="form.errors.rate" required>
                <NumberInput id="rate" v-model="form.rate" :min="0" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="legacy-sanction-id" label="Id legado (financiero)" :error="form.errors.legacy_sanction_id">
                <TextInput id="legacy-sanction-id" v-model="form.legacy_sanction_id"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
