<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import type { Property } from '@/private/types/treasury/Property';

const { property } = defineProps<{
    property: Property;
}>();

const form = useForm({
    purpose: null as string | null,
});

function submit() {
    form.post(store(property).url);
}
</script>

<template>
    <Layout title="Generar Paz y Salvo">
        <template #actions>
            <ActionButtons enable-submit @submit="submit"></ActionButtons>
        </template>

        <div class="alert alert-info">
            <strong>Generar paz y salvo para el predio {{ property.cadastral_code }}</strong>
        </div>

        <form @submit.prevent="submit">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Propósito (opcional)</label>
                    <input type="text" class="form-control" :class="{ 'is-invalid': form.errors.purpose }"
                        v-model="form.purpose">
                    <div v-if="form.errors.purpose" class="invalid-feedback">{{ form.errors.purpose }}</div>
                </div>
            </div>
        </form>
    </Layout>
</template>
