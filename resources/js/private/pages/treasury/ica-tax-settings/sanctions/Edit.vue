<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import IcaTax from '@/private/layouts/IcaTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/SanctionController';
import type { ICATaxSanction } from '@/private/types/treasury/settings/ICATaxSanction';

const props = defineProps<{ sanction: ICATaxSanction }>();

const form = useForm({
    name: props.sanction.name,
    rate: props.sanction.rate,
    legacy_sanction_id: props.sanction.legacy_sanction_id,
});
</script>

<template>
    <FormPage :layout="IcaTax" title="Editar Sanción ICA" :form="form" @submit="form.put(update(sanction))">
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
