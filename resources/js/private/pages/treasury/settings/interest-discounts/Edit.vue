<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import FilterField from '@/private/components/FilterField.vue';
import type { PropertyTaxInterestDiscount } from '@/private/types/treasury/settings/PropertyTaxInterestDiscount';

const routePrefix = 'private.treasury.property_tax_settings.interest_discounts';

const props = defineProps<{ interestDiscount: PropertyTaxInterestDiscount }>();

const form = useForm({
    value: props.interestDiscount.value,
    applies_from_year: props.interestDiscount.applies_from_year,
    applies_to_year: props.interestDiscount.applies_to_year,
});
</script>

<template>
    <Layout title="Editar Descuento de Intereses">
        <form class="px-3" @submit.prevent="form.put(route(routePrefix + '.update', interestDiscount.id))">
            <div class="row g-3 mb-3">
                <FilterField id="value" v-model="form.value" label="Valor" type="number"></FilterField>
                <FilterField id="applies-from-year" v-model="form.applies_from_year" label="Vigencia inicial" type="number"></FilterField>
                <FilterField id="applies-to-year" v-model="form.applies_to_year" label="Vigencia final" type="number"></FilterField>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Guardar</button>
        </form>
    </Layout>
</template>
