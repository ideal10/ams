<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import FilterField from '@/private/components/FilterField.vue';
import type { PropertyTaxIncentiveDiscount } from '@/private/types/treasury/settings/PropertyTaxIncentiveDiscount';

const routePrefix = 'private.treasury.property_tax_settings.incentive_discounts';

const props = defineProps<{ incentiveDiscount: PropertyTaxIncentiveDiscount }>();

const form = useForm({
    value: props.incentiveDiscount.value,
    applies_from_year: props.incentiveDiscount.applies_from_year,
    applies_to_year: props.incentiveDiscount.applies_to_year,
    applies_from_month: props.incentiveDiscount.applies_from_month,
    applies_to_month: props.incentiveDiscount.applies_to_month,
});
</script>

<template>
    <Layout title="Editar Descuento Incentivo">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <form class="px-3" @submit.prevent="form.put(route(routePrefix + '.update', incentiveDiscount.id))">
            <div class="row g-3 mb-3">
                <FilterField id="value" v-model="form.value" label="Valor (%)" type="number"></FilterField>
                <FilterField id="applies-from-year" v-model="form.applies_from_year" label="Vigencia inicial (año)" type="number"></FilterField>
                <FilterField id="applies-to-year" v-model="form.applies_to_year" label="Vigencia final (año)" type="number"></FilterField>
                <FilterField id="applies-from-month" v-model="form.applies_from_month" label="Mes desde" type="number"></FilterField>
                <FilterField id="applies-to-month" v-model="form.applies_to_month" label="Mes hasta" type="number"></FilterField>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Guardar</button>
        </form>
    </Layout>
</template>
