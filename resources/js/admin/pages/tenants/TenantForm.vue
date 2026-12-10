<script setup lang="ts">
import { computed } from 'vue';
import type { InertiaForm } from '@inertiajs/vue3';
import type { Tenant } from '@/shared/types/models/Tenant';
import type { DatabaseCredentials } from '@/shared/types/DatabaseCredentials';

const { form, databaseCredentials } = defineProps<{
    form: InertiaForm<Tenant>,
    databaseCredentials?: DatabaseCredentials
}>();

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
        </div>
    </form>
</template>
