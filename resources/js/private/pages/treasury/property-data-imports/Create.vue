<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController';

const { types } = defineProps<{
    types: { value: string; label: string }[];
}>();

const form = useForm({
    type: 'igac_r1',
    file: null as File | null,
});

function submit() {
    form.post(store().url);
}
</script>

<template>
    <Layout title="Nueva Importación de Datos Prediales">
        <template #actions>
            <ActionButtons enable-submit @submit="submit"></ActionButtons>
        </template>

        <form @submit.prevent="submit">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Tipo de archivo</label>
                    <select v-model="form.type" class="form-select" :class="{ 'is-invalid': form.errors.type }">
                        <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                    </select>
                    <div v-if="form.errors.type" class="invalid-feedback">{{ form.errors.type }}</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Archivo IGAC</label>
                    <input type="file" class="form-control" :class="{ 'is-invalid': form.errors.file }"
                        @input="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null">
                    <div v-if="form.errors.file" class="invalid-feedback">{{ form.errors.file }}</div>
                    <div class="form-text">
                        R1/R2 anual: líneas de 312/297 caracteres. Resolución: líneas de 410 caracteres. Codificación Windows-1252.
                    </div>
                </div>
            </div>
        </form>
    </Layout>
</template>
