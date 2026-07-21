<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import type { Property } from '@/private/types/treasury/Property';

const { property } = defineProps<{
    property: Property;
}>();

const form = useForm({
    years: '' as string,
    reason: '',
    resolution_number: '',
    amount: null as number | null,
    document: null as File | null,
});

function submit() {
    form.transform((data) => ({
        ...data,
        years: data.years
            .split(',')
            .map((year: string) => year.trim())
            .filter((year: string) => year !== '')
            .map(Number),
    })).post(store(property).url);
}
</script>

<template>
    <Layout title="Registrar Condonación">
        <template #actions>
            <ActionButtons enable-submit @submit="submit"></ActionButtons>
        </template>

        <div class="alert alert-info">
            <strong>Registrar condonación de deuda predial para el predio {{ property.cadastral_code }}</strong>
        </div>

        <form @submit.prevent="submit">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Vigencias (separadas por coma)</label>
                    <input type="text" class="form-control" :class="{ 'is-invalid': form.errors.years }"
                        v-model="form.years" placeholder="2023, 2024">
                    <div v-if="form.errors.years" class="invalid-feedback">{{ form.errors.years }}</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Monto condonado</label>
                    <input type="number" step="0.01" class="form-control" :class="{ 'is-invalid': form.errors.amount }"
                        v-model.number="form.amount">
                    <div v-if="form.errors.amount" class="invalid-feedback">{{ form.errors.amount }}</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Número de resolución</label>
                    <input type="text" class="form-control" :class="{ 'is-invalid': form.errors.resolution_number }"
                        v-model="form.resolution_number">
                    <div v-if="form.errors.resolution_number" class="invalid-feedback">{{ form.errors.resolution_number }}</div>
                </div>

                <div class="col-md-12">
                    <label class="form-label">Motivo</label>
                    <textarea class="form-control" :class="{ 'is-invalid': form.errors.reason }"
                        v-model="form.reason"></textarea>
                    <div v-if="form.errors.reason" class="invalid-feedback">{{ form.errors.reason }}</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Documento soporte (obligatorio)</label>
                    <input type="file" class="form-control" :class="{ 'is-invalid': form.errors.document }"
                        @input="form.document = ($event.target as HTMLInputElement).files?.[0] ?? null">
                    <div v-if="form.errors.document" class="invalid-feedback">{{ form.errors.document }}</div>
                    <div class="form-text">
                        Resolución u otro documento que soporte la condonación (PDF o imagen, máx. 10 MB).
                    </div>
                </div>
            </div>
        </form>
    </Layout>
</template>
