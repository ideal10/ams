<script setup lang="ts">
import { ref, computed } from 'vue';
import type { InertiaForm } from '@inertiajs/vue3';
import type { Tenant } from '@/shared/types/models/Tenant';
import { processorDefaults, type PaymentProcessors } from '@/shared/types/PaymentProcessors';
import type { DatabaseCredentials } from '@/shared/types/DatabaseCredentials';

const { form, databaseCredentials } = defineProps<{
    form: InertiaForm<Tenant>,
    databaseCredentials?: DatabaseCredentials
}>();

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

const testTab = ref(false);
const processorTarget = computed(() => {
    return testTab.value ? form.test_payment_processors : form.payment_processors;
});

function togglePaymentProcessor<K extends keyof PaymentProcessors>(processor: K) {
    processorTarget.value[processor] = processorTarget.value[processor] === null
        ? processorDefaults[processor]
        : null;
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

        <div v-if="form.legacy_database_credentials" class="mb-5">
            <h3 class="mb-4">Legacy Database Credentials</h3>

            <div class="mb-3 row">
                <div class="col">
                    <label for="legacy_database_credentials_database" class="form-label">Database</label>
                    <input type="text" id="legacy_database_credentials_database" class="form-control" required v-model="form.legacy_database_credentials.database">
                    <p class="invalid-feedback">{{ form.errors['legacy_database_credentials.database'] }}</p>
                </div>

                <div class="col">
                    <label for="legacy_database_credentials_username" class="form-label">Username</label>
                    <input type="text" id="legacy_database_credentials_username" class="form-control" required v-model="form.legacy_database_credentials.username">
                    <p class="invalid-feedback">{{ form.errors['legacy_database_credentials.username'] }}</p>
                </div>

                <div class="col">
                    <label for="legacy_database_credentials_password" class="form-label">Password</label>
                    <input type="password" id="legacy_database_credentials_password" class="form-control" required v-model="form.legacy_database_credentials.password">
                    <p class="invalid-feedback">{{ form.errors['legacy_database_credentials.password'] }}</p>
                </div>
            </div>
        </div>

        <div v-if="processorTarget" class="mb-5">
            <h3 class="mb-4">Payment Processors</h3>

            <ul class="nav nav-tabs mb-3" id="testTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link" :class="{ 'active': !testTab }" type="button" @click="testTab = false">Production</button>
                </li>

                <li class="nav-item" role="presentation">
                    <button class="nav-link" :class="{ 'active': testTab }" type="button" @click="testTab = true">Testing</button>
                </li>
            </ul>

            <div class="d-flex flex-wrap gap-3">
                <div class="border rounded p-3">
                    <h5 class="mb-3">
                        <input type="checkbox" class="form-check-input me-2" @input="togglePaymentProcessor('wompi')" :checked="processorTarget.wompi !== null">
                        Wompi
                    </h5>

                    <div v-if="processorTarget.wompi">
                        <div class="mb-3">
                            <label for="wompi_public_key" class="form-label">Public Key</label>
                            <input type="text" id="wompi_public_key" class="form-control" v-model="processorTarget.wompi.public_key" required>
                        </div>

                        <div class="mb-3">
                            <label for="wompi_private_key" class="form-label">Private Key</label>
                            <input type="text" id="wompi_private_key" class="form-control" v-model="processorTarget.wompi.private_key" required>
                        </div>

                        <div class="mb-3">
                            <label for="wompi_events_secret" class="form-label">Events Secret</label>
                            <input type="text" id="wompi_events_secret" class="form-control" v-model="processorTarget.wompi.events_secret" required>
                        </div>

                        <div class="mb-3">
                            <label for="wompi_integrity_secret" class="form-label">Integrity Secret</label>
                            <input type="text" id="wompi_integrity_secret" class="form-control" v-model="processorTarget.wompi.integrity_secret" required>
                        </div>
                    </div>
                </div>

                <div class="border rounded p-3">
                    <h5 class="mb-3">
                        <input type="checkbox" class="form-check-input me-2" @input="togglePaymentProcessor('ecollect')" :checked="processorTarget.ecollect !== null">
                        Ecollect
                    </h5>

                    <div v-if="processorTarget.ecollect">
                        <div class="mb-3">
                            <label for="ecollect_api_key" class="form-label">API Key</label>
                            <input type="text" id="ecollect_api_key" class="form-control" v-model="processorTarget.ecollect.api_key" required>
                        </div>

                        <div class="mb-3">
                            <label for="ecollect_entity_code" class="form-label">Entity Code</label>
                            <input type="text" id="ecollect_entity_code" class="form-control" v-model="processorTarget.ecollect.entity_code" required>
                        </div>

                        <div class="mb-3">
                            <label for="ecollect_service_code" class="form-label">Service Code</label>
                            <input type="text" id="ecollect_service_code" class="form-control" v-model="processorTarget.ecollect.service_code" required>
                        </div>
                    </div>
                </div>

                <div class="border rounded p-3">
                    <h5 class="mb-3">
                        <input type="checkbox" class="form-check-input me-2" @input="togglePaymentProcessor('nuvei')" :checked="processorTarget.nuvei !== null">
                        Nuvei
                    </h5>

                    <div v-if="processorTarget.nuvei">
                        <div class="mb-3">
                            <label for="nuvei_api_key" class="form-label">API Key</label>
                            <input type="text" id="nuvei_api_key" class="form-control" v-model="processorTarget.nuvei.api_key" required>
                        </div>

                        <div class="mb-3">
                            <label for="nuvei_api_login" class="form-label">API Login</label>
                            <input type="text" id="nuvei_api_login" class="form-control" v-model="processorTarget.nuvei.api_login" required>
                        </div>
                    </div>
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

                <div class="col">
                    <label for="department" class="form-label">Department</label>
                    <input type="text" id="department" class="form-control" :class="{ 'is-invalid': form.errors.department }" required v-model="form.department">
                    <p class="invalid-feedback">{{ form.errors.department }}</p>
                </div>

                <div class="col">
                    <label for="entity" class="form-label">Entity</label>
                    <input type="text" id="entity" class="form-control" :class="{ 'is-invalid': form.errors.entity }" required v-model="form.entity">
                    <p class="invalid-feedback">{{ form.errors.entity }}</p>
                </div>
            </div>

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
                    <div v-if="form.image_url">
                        <img class="img-thumbnail d-block" :src="form.image_url" width="192" height="192">
                        <p class="px-1 form-text">Current Image</p>
                    </div>

                    <div v-if="imagePreview">
                        <img class="img-thumbnail d-block" :src="imagePreview" width="192" height="192">
                        <p class="px-1 form-text">New Image</p>
                    </div>
                </div>

                <input class="form-control mb-3" id="image" @input="setFormImageFile" type="file" accept="image/png">
                <button type="button" class="btn btn-danger mb-3" @click="removeImage()">Remove Image</button>
            </div>
        </div>
    </form>
</template>
