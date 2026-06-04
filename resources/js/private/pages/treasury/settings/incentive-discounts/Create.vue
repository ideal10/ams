<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import FilterField from '@/private/components/FilterField.vue';

const routePrefix = 'private.treasury.property_tax_settings.incentive_discounts';

const form = useForm({
    value: null as number | null,
    applies_from_year: null as number | null,
    applies_to_year: null as number | null,
    applies_from_month: null as number | null,
    applies_to_month: null as number | null,
});
</script>

<template>
    <Layout title="Crear Descuento Incentivo">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <form class="px-3" @submit.prevent="form.post(route(routePrefix + '.store'))">
            <div class="row g-3 mb-3">
                <FilterField id="value" v-model="form.value" label="Valor (%)" type="number"></FilterField>
                <FilterField id="applies-from-year" v-model="form.applies_from_year" label="Vigencia inicial (año)" type="number"></FilterField>
                <FilterField id="applies-to-year" v-model="form.applies_to_year" label="Vigencia final (año)" type="number"></FilterField>
                <FilterField id="applies-from-month" v-model="form.applies_from_month" label="Mes desde" type="number"></FilterField>
                <FilterField id="applies-to-month" v-model="form.applies_to_month" label="Mes hasta" type="number"></FilterField>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Crear</button>
        </form>
    </Layout>
</template>
