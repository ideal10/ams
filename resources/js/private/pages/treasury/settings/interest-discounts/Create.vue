<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import FilterField from '@/private/components/FilterField.vue';

const routePrefix = 'private.treasury.property_tax_settings.interest_discounts';

const form = useForm({
    value: null,
    applies_from_year: null,
    applies_to_year: null,
});
</script>

<template>
    <Layout title="Crear Descuento de Intereses">
        <form class="px-3" @submit.prevent="form.post(route(routePrefix + '.store'))">
            <div class="row g-3 mb-3">
                <FilterField id="value" v-model="form.value" label="Valor" type="number"></FilterField>
                <FilterField id="applies-from-year" v-model="form.applies_from_year" label="Vigencia inicial" type="number"></FilterField>
                <FilterField id="applies-to-year" v-model="form.applies_to_year" label="Vigencia final" type="number"></FilterField>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Crear</button>
        </form>
    </Layout>
</template>
