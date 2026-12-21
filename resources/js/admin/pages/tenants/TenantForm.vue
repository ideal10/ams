<script setup lang="ts">
import { computed } from 'vue';
import type { InertiaForm } from '@inertiajs/vue3';
import type { Tenant } from '@/shared/types/models/Tenant';
import type { DatabaseCredentials } from '@/shared/types/DatabaseCredentials';

const { form, databaseCredentials, logo, signature, managesEntitySettings = true } = defineProps<{
    form: InertiaForm<Tenant>,
    databaseCredentials?: DatabaseCredentials,
    logo?: string | null,
    signature?: string | null,
    // False once the tenant has tenant-settings on: its staff edit these in Office.
    managesEntitySettings?: boolean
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

                <div v-if="managesEntitySettings" class="col">
                    <label for="department" class="form-label">Department</label>
                    <input type="text" id="department" class="form-control" :class="{ 'is-invalid': form.errors.department }" required v-model="form.department">
                    <p class="invalid-feedback">{{ form.errors.department }}</p>
                </div>

                <div v-if="managesEntitySettings" class="col">
                    <label for="entity" class="form-label">Entity</label>
                    <input type="text" id="entity" class="form-control" :class="{ 'is-invalid': form.errors.entity }" required v-model="form.entity">
                    <p class="invalid-feedback">{{ form.errors.entity }}</p>
                </div>
            </div>

            <p v-if="!managesEntitySettings" class="form-text">
                This tenant has tenant-settings on: its staff edit the entity's business data, logo and signature in Office.
            </p>

            <template v-if="managesEntitySettings">
                <div class="mb-3 row">
                    <div class="col">
                        <label for="slogan" class="form-label">Slogan</label>
                        <input type="text" id="slogan" class="form-control" :class="{ 'is-invalid': form.errors.slogan }" required v-model="form.slogan">
                        <p class="invalid-feedback">{{ form.errors.slogan }}</p>
                    </div>
                </div>

                <div class="mb-3 row">
                    <div class="col">
                        <label for="address" class="form-label">Address</label>
                        <input type="text" id="address" class="form-control" :class="{ 'is-invalid': form.errors.address }" required v-model="form.address">
                        <p class="invalid-feedback">{{ form.errors.address }}</p>
                    </div>
                </div>

                <div class="mb-3 row">
                    <div class="col">
                        <label for="identification_number" class="form-label">Identification Number</label>
                        <input type="text" id="identification_number" class="form-control" :class="{ 'is-invalid': form.errors.identification_number }" required v-model="form.identification_number">
                        <p class="invalid-feedback">{{ form.errors.identification_number }}</p>
                    </div>

                    <div class="col">
                        <label for="bank_account" class="form-label">Bank Account</label>
                        <input type="text" id="bank_account" class="form-control" :class="{ 'is-invalid': form.errors.bank_account }" required v-model="form.bank_account">
                        <p class="invalid-feedback">{{ form.errors.bank_account }}</p>
                    </div>
                </div>

                <div class="mb-3 row">
                    <div class="col">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" class="form-control" :class="{ 'is-invalid': form.errors.email }" required v-model="form.email">
                        <p class="invalid-feedback">{{ form.errors.email }}</p>
                    </div>

                    <div class="col">
                        <label for="website" class="form-label">Website</label>
                        <input type="text" id="website" class="form-control" :class="{ 'is-invalid': form.errors.website }" required v-model="form.website">
                        <p class="invalid-feedback">{{ form.errors.website }}</p>
                    </div>

                    <div class="col">
                        <label for="phone_number" class="form-label">Phone Number</label>
                        <input type="text" id="phone_number" class="form-control" :class="{ 'is-invalid': form.errors.phone_number }" required v-model="form.phone_number">
                        <p class="invalid-feedback">{{ form.errors.phone_number }}</p>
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
            </template>
        </div>
    </form>
</template>
