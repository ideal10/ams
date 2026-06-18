<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import FilterField from '@/private/components/FilterField.vue';

const routePrefix = 'private.treasury.property_tax_settings.statutes';

const form = useForm({
    name: null as string | null,
    applies_from_year: null as number | null,
    applies_to_year: null as number | null,
    applies_from_month: null as number | null,
    applies_to_month: null as number | null,
    administrative_charge: null as number | null,
    has_incentive_discount_on_debt: true,
    interest_start_year: null as number | null,
    interest_start_month: null as number | null,
});
</script>

<template>
    <Layout title="Crear Estatuto Predial">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <form class="px-3" @submit.prevent="form.post(route(routePrefix + '.store'))">
            <div class="row g-3 mb-3">
                <FilterField id="name" v-model="form.name" label="Nombre" class="col-12 col-md-6"></FilterField>
                <FilterField id="administrative-charge" v-model="form.administrative_charge" label="Cargo Administrativo" type="number"></FilterField>
            </div>

            <div class="row g-3 mb-3">
                <FilterField id="applies-from-year" v-model="form.applies_from_year" label="Vigencia inicial (año)" type="number"></FilterField>
                <FilterField id="applies-to-year" v-model="form.applies_to_year" label="Vigencia final (año)" type="number"></FilterField>
                <FilterField id="applies-from-month" v-model="form.applies_from_month" label="Vigencia inicial (mes)" type="number"></FilterField>
                <FilterField id="applies-to-month" v-model="form.applies_to_month" label="Vigencia final (mes)" type="number"></FilterField>
            </div>

            <div class="row g-3 mb-3">
                <FilterField id="interest-start-year" v-model="form.interest_start_year" label="Inicio interés (año)" type="number"></FilterField>
                <FilterField id="interest-start-month" v-model="form.interest_start_month" label="Inicio interés (mes)" type="number"></FilterField>
            </div>

            <div class="mb-3 form-check">
                <input id="has-incentive-discount" class="form-check-input" type="checkbox" v-model="form.has_incentive_discount_on_debt">
                <label class="form-check-label" for="has-incentive-discount">Descuento incentivo en deuda</label>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Crear</button>
        </form>
    </Layout>
</template>
