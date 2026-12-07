<script setup lang="ts">
import { computed } from 'vue';
import type { InertiaForm } from '@inertiajs/vue3';
import type { Tenant } from '@/shared/types/models/Tenant';
import type { DatabaseCredentials } from '@/shared/types/DatabaseCredentials';

const { form, databaseCredentials, logo, signature } = defineProps<{
    form: InertiaForm<Tenant>,
    databaseCredentials?: DatabaseCredentials,
    logo?: string | null,
    signature?: string | null
}>();

// Inertia only submits fields present in the form's defaults, and neither
// Create nor Edit seed the form with these (they aren't model attributes),
// so without this the files are silently dropped from every request
// regardless of whether one was picked.
form.defaults('image_file', form.image_file ?? null);
form.defaults('signature_file', form.signature_file ?? null);

const imagePreview = computed(() => {
    return form.image_file ? URL.createObjectURL(form.image_file) : null
});

function setFormImageFile(event: Event) {
    if (!event.target) return;
    const target = event.target as HTMLInputElement;
    if (target.files && target.files.length > 0) {
        form.image_file = target.files[0];
    } else {
        form.image_file = null;
    }
}

const signaturePreview = computed(() => {
    return form.signature_file ? URL.createObjectURL(form.signature_file) : null
});

function setFormSignatureFile(event: Event) {
    if (!event.target) return;
    const target = event.target as HTMLInputElement;
    if (target.files && target.files.length > 0) {
        form.signature_file = target.files[0];
    } else {
        form.signature_file = null;
    }
}

function removeSignature() {
    form.signature_file = null;
    (document.getElementById('signature') as HTMLInputElement).value = '';
}

function removeDomain(index: number) {
    form.domains.splice(index, 1);
}

const canAddEmptyDomain = computed(() => {
    // Allow adding an empty domain if there are no domains or all existing domains have a non-empty value
    // This prevents adding a new empty domain if one already exists
    return form.domains.length === 0 || form.domains.every(domain => domain.domain !== '');
});

function addEmptyDomain() {
    if (canAddEmptyDomain.value) {
        form.domains.push({ domain: '' });
    }
}

function removeImage() {
    form.image_file = null;
    (document.getElementById('image') as HTMLInputElement).value = '';
}
</script>

<template>
    <form @submit.prevent>
        <div class="mb-5">
            <h3 class="mb-4">Domains</h3>

            <div class="mb-3">
                <div class="d-flex flex-wrap gap-3 mb-3">
                    <div v-for="(domain, index) in form.domains" :key="index">
                        <div class="input-group">
                            <input type="text" class="form-control" v-model="domain.domain">
                            <button type="button" class="btn btn-danger" @click="removeDomain(index)">Remove</button>
                        </div>
                    </div>
                </div>

                <button type="button" class="btn btn-primary" @click="addEmptyDomain" :disabled="!canAddEmptyDomain">Add Empty Domain</button>
            </div>
        </div>

        <div v-if="databaseCredentials" class="mb-5">
            <h3 class="mb-4">Database Credentials</h3>

            <div class="mb-3 row">
                <div class="col">
                    <label for="database_credentials_database" class="form-label">Database</label>
                    <input type="text" id="database_credentials_database" class="form-control" disabled v-model="databaseCredentials.database">
                </div>

                <div class="col">
                    <label for="database_credentials_username" class="form-label">Username</label>
                    <input type="text" id="database_credentials_username" class="form-control" disabled v-model="databaseCredentials.username">
                </div>
            </div>
        </div>

        <div class="mb-5">
            <h3 class="mb-4">Information</h3>

            <div class="mb-3 row">
                <div class="col">
                    <label for="name" class="form-label">Name</label>
                    <input type="text" id="name" class="form-control" :class="{ 'is-invalid': form.errors.name }" required v-model="form.name">
                    <p class="invalid-feedback">{{ form.errors.name }}</p>
                </div>
            </div>

            <div class="mb-3">
                <label for="image" class="form-label mb-3">Image</label>

                <div class="mb-4 d-flex justify-content-around">
                    <div v-if="logo">
                        <img class="img-thumbnail d-block" :src="logo" width="192" height="192">
                        <p class="px-1 form-text">Current Image</p>
                    </div>

                    <div v-if="imagePreview">
                        <img class="img-thumbnail d-block" :src="imagePreview" width="192" height="192">
                        <p class="px-1 form-text">New Image</p>
                    </div>
                </div>

                <input class="form-control mb-3" :class="{ 'is-invalid': form.errors.image_file }" id="image" @input="setFormImageFile" type="file" accept="image/png,image/jpeg">
                <p class="invalid-feedback">{{ form.errors.image_file }}</p>
                <button type="button" class="btn btn-danger mb-3" @click="removeImage()">Remove Image</button>
            </div>

            <div class="mb-3">
                <label for="signature" class="form-label mb-3">Signature</label>

                <div class="mb-4 d-flex justify-content-around">
                    <div v-if="signature">
                        <img class="img-thumbnail d-block" :src="signature" width="192" height="192">
                        <p class="px-1 form-text">Current Signature</p>
                    </div>

                    <div v-if="signaturePreview">
                        <img class="img-thumbnail d-block" :src="signaturePreview" width="192" height="192">
                        <p class="px-1 form-text">New Signature</p>
                    </div>
                </div>

                <input class="form-control mb-3" :class="{ 'is-invalid': form.errors.signature_file }" id="signature" @input="setFormSignatureFile" type="file" accept="image/png,image/jpeg">
                <p class="invalid-feedback">{{ form.errors.signature_file }}</p>
                <button type="button" class="btn btn-danger mb-3" @click="removeSignature()">Remove Signature</button>
            </div>
        </div>
    </form>
</template>
