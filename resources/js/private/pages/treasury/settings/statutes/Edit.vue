<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import FilterField from '@/private/components/FilterField.vue';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';

const routePrefix = 'private.treasury.property_tax_settings.statutes';

const props = defineProps<{ statute: PropertyTaxStatute }>();

const form = useForm({
    name: props.statute.name,
    applies_from_year: props.statute.applies_from_year,
    applies_to_year: props.statute.applies_to_year,
    applies_from_month: props.statute.applies_from_month,
    applies_to_month: props.statute.applies_to_month,
    administrative_charge: props.statute.administrative_charge,
    has_incentive_discount_on_debt: props.statute.has_incentive_discount_on_debt,
    interest_start_year: props.statute.interest_start_year,
    interest_start_month: props.statute.interest_start_month,
});
</script>

<template>
    <Layout title="Editar Estatuto Predial">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <form class="px-3" @submit.prevent="form.put(route(routePrefix + '.update', statute.id))">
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

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Guardar</button>
        </form>
    </Layout>
</template>
