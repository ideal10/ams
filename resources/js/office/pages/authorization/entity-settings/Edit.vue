<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Authorization/EntitySettingController';

type EntitySettings = {
    entity: string | null;
    department: string | null;
    identification_type: string | null;
    identification_number: string | null;
    slogan: string | null;
    address: string | null;
    email: string | null;
    website: string | null;
    phone_number: string | null;
    bank_account: string | null;
    payroll_operator: string | null;
};

const props = defineProps<{ settings: EntitySettings }>();

const form = useForm({
    entity: props.settings.entity,
    department: props.settings.department,
    identification_type: props.settings.identification_type,
    identification_number: props.settings.identification_number,
    slogan: props.settings.slogan,
    address: props.settings.address,
    email: props.settings.email,
    website: props.settings.website,
    phone_number: props.settings.phone_number,
    bank_account: props.settings.bank_account,
});
</script>

<template>
    <FormPage title="Datos de la entidad" :form="form" @submit="form.patch(update())">
        <FormSection title="Identidad">
            <FormField id="entity" label="Nombre legal (se imprime en los documentos)" :error="form.errors.entity">
                <TextInput id="entity" v-model="form.entity" :error="form.errors.entity"></TextInput>
            </FormField>
            <FormField id="department" label="Departamento" :error="form.errors.department">
                <TextInput id="department" v-model="form.department" :error="form.errors.department"></TextInput>
            </FormField>
            <FormField id="identification_type" label="Tipo de identificación" :error="form.errors.identification_type">
                <TextInput id="identification_type" v-model="form.identification_type" :error="form.errors.identification_type"></TextInput>
            </FormField>
            <FormField id="identification_number" label="NIT" :error="form.errors.identification_number">
                <TextInput id="identification_number" v-model="form.identification_number" :error="form.errors.identification_number"></TextInput>
            </FormField>
            <FormField id="slogan" label="Lema" :error="form.errors.slogan">
                <TextInput id="slogan" v-model="form.slogan" :error="form.errors.slogan"></TextInput>
            </FormField>
        </FormSection>

        <FormSection title="Contacto">
            <FormField id="address" label="Dirección" :error="form.errors.address">
                <TextInput id="address" v-model="form.address" :error="form.errors.address"></TextInput>
            </FormField>
            <FormField id="phone_number" label="Teléfono" :error="form.errors.phone_number">
                <TextInput id="phone_number" v-model="form.phone_number" :error="form.errors.phone_number"></TextInput>
            </FormField>
            <FormField id="email" label="Correo electrónico" :error="form.errors.email">
                <TextInput id="email" v-model="form.email" :error="form.errors.email"></TextInput>
            </FormField>
            <FormField id="website" label="Sitio web" :error="form.errors.website">
                <TextInput id="website" v-model="form.website" :error="form.errors.website"></TextInput>
            </FormField>
        </FormSection>

        <FormSection title="Pagos y nómina">
            <FormField id="bank_account" label="Cuenta bancaria de débito" :error="form.errors.bank_account">
                <TextInput id="bank_account" v-model="form.bank_account" :error="form.errors.bank_account"></TextInput>
            </FormField>
            <FormField id="payroll_operator" label="Operador de nómina (lo define Financiero)">
                <TextInput id="payroll_operator" :model-value="settings.payroll_operator" disabled></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
