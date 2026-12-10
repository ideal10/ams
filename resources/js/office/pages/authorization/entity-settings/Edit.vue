<script setup lang="ts">
import { computed } from 'vue';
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

const props = defineProps<{
    settings: EntitySettings;
    logo: string | null;
    signature: string | null;
}>();

// Files cannot be sent with PATCH, so the update is a POST spoofing the method.
const form = useForm({
    _method: 'patch',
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
    payroll_operator: props.settings.payroll_operator,
    logo_file: null as File | null,
    signature_file: null as File | null,
});

const logoPreview = computed(() => form.logo_file ? URL.createObjectURL(form.logo_file) : null);
const signaturePreview = computed(() => form.signature_file ? URL.createObjectURL(form.signature_file) : null);

function submit() {
    form.post(update().url, {
        onSuccess: () => {
            form.reset('logo_file', 'signature_file');
            (document.getElementById('logo_file') as HTMLInputElement).value = '';
            (document.getElementById('signature_file') as HTMLInputElement).value = '';
        },
    });
}
</script>

<template>
    <FormPage title="Datos de la entidad" :form="form" @submit="submit">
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
            <FormField
                id="payroll_operator"
                label="Operador de nómina"
                :error="form.errors.payroll_operator"
                hint="Formato de las planillas: SOI, Asopagos o Aportes En Linea. Financiero también puede actualizarlo."
            >
                <TextInput id="payroll_operator" v-model="form.payroll_operator" :error="form.errors.payroll_operator"></TextInput>
            </FormField>
        </FormSection>

        <FormSection title="Imágenes de los documentos PDF">
            <FormField
                id="logo_file"
                label="Logo del membrete"
                :error="form.errors.logo_file"
                hint="PNG o JPG. Déjelo vacío para conservar el actual."
            >
                <input
                    id="logo_file"
                    type="file"
                    class="form-control form-control-sm"
                    :class="{ 'is-invalid': form.errors.logo_file }"
                    accept="image/png,image/jpeg"
                    @input="form.logo_file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                >
                <div class="d-flex gap-3 mt-2">
                    <figure v-if="logo" class="mb-0">
                        <img class="img-thumbnail d-block" :src="logo" alt="Logo actual" width="160">
                        <figcaption class="form-text">Actual</figcaption>
                    </figure>
                    <figure v-if="logoPreview" class="mb-0">
                        <img class="img-thumbnail d-block" :src="logoPreview" alt="Logo nuevo" width="160">
                        <figcaption class="form-text">Nuevo</figcaption>
                    </figure>
                </div>
            </FormField>
            <FormField
                id="signature_file"
                label="Firma"
                :error="form.errors.signature_file"
                hint="PNG o JPG. Déjelo vacío para conservar la actual."
            >
                <input
                    id="signature_file"
                    type="file"
                    class="form-control form-control-sm"
                    :class="{ 'is-invalid': form.errors.signature_file }"
                    accept="image/png,image/jpeg"
                    @input="form.signature_file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                >
                <div class="d-flex gap-3 mt-2">
                    <figure v-if="signature" class="mb-0">
                        <img class="img-thumbnail d-block" :src="signature" alt="Firma actual" width="160">
                        <figcaption class="form-text">Actual</figcaption>
                    </figure>
                    <figure v-if="signaturePreview" class="mb-0">
                        <img class="img-thumbnail d-block" :src="signaturePreview" alt="Firma nueva" width="160">
                        <figcaption class="form-text">Nueva</figcaption>
                    </figure>
                </div>
            </FormField>
        </FormSection>
    </FormPage>
</template>
