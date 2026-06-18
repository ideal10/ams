<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import FilterField from '@/private/components/FilterField.vue';

const routePrefix = 'private.treasury.interest_rates';

const form = useForm({
    applies_in_year: null,
    applies_in_month: null,
    late_rate: null,
    current_rate: null,
});
</script>

<template>
    <Layout title="Crear Tasa de Interés">
        <form class="px-3" @submit.prevent="form.post(route(routePrefix + '.store'))">
            <div class="row g-3 mb-3">
                <FilterField id="applies-in-year" v-model="form.applies_in_year" label="Año" type="number"></FilterField>
                <FilterField id="applies-in-month" v-model="form.applies_in_month" label="Mes" type="number"></FilterField>
                <FilterField id="late-rate" v-model="form.late_rate" label="Porcentaje moratorio" type="number"></FilterField>
                <FilterField id="current-rate" v-model="form.current_rate" label="Porcentaje corriente" type="number"></FilterField>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Crear</button>
        </form>
    </Layout>
</template>
