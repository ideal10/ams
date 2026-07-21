<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/HumanResources/PayrollSheetController';
import { monthList } from '@/private/formatting';

const { fiscalYears, format } = defineProps<{
    fiscalYears: Array<{ value: number; name: number }>;
    format: string;
}>();

const months = monthList();

const form = useForm({
    fiscal_year: null as number | null,
    month: null as number | null,
    file: null as File | null,
});

function submit() {
    form.post(store().url);
}
</script>

<template>
    <Layout title="Cargar Planilla de Nómina">
        <template #actions>
            <ActionButtons enable-submit @submit="submit"></ActionButtons>
        </template>

        <div class="alert alert-info">
            <strong>Operador de planilla configurado: {{ format }}</strong>
        </div>

        <form @submit.prevent="submit">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Vigencia (año de pensión)</label>
                    <select class="form-select" :class="{ 'is-invalid': form.errors.fiscal_year }"
                        v-model.number="form.fiscal_year">
                        <option :value="null" disabled>Seleccione un año</option>
                        <option v-for="year in fiscalYears" :key="year.value" :value="year.value">{{ year.name }}</option>
                    </select>
                    <div v-if="form.errors.fiscal_year" class="invalid-feedback">{{ form.errors.fiscal_year }}</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Mes de pensión</label>
                    <select class="form-select" :class="{ 'is-invalid': form.errors.month }"
                        v-model.number="form.month">
                        <option :value="null" disabled>Seleccione un mes</option>
                        <option v-for="month in months" :key="month.value" :value="month.value">{{ month.name }}</option>
                    </select>
                    <div v-if="form.errors.month" class="invalid-feedback">{{ form.errors.month }}</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Archivo Excel (.xls, .xlsx)</label>
                    <input type="file" class="form-control" :class="{ 'is-invalid': form.errors.file }"
                        @input="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null">
                    <div v-if="form.errors.file" class="invalid-feedback">{{ form.errors.file }}</div>
                </div>
            </div>

            <div v-if="(form.errors as Record<string, string>).parse" class="alert alert-danger mt-3">
                {{ (form.errors as Record<string, string>).parse }}
            </div>
        </form>
    </Layout>
</template>
