<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import FilterField from '@/private/components/FilterField.vue';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxRateFilter } from '@/private/types/treasury/settings/PropertyTaxRateFilter';

const routePrefix = 'private.treasury.property_tax_settings.rate_settings';

defineProps<{
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
    rateFilters: Pick<PropertyTaxRateFilter, 'id' | 'type'>[];
}>();

const rateTypeOptions = [
    { value: 'property', label: 'Predial' },
    { value: 'fire_department', label: 'Bomberos' },
    { value: 'environmental', label: 'Ambiental' },
    { value: 'street_lighting', label: 'Alumbrado Público' },
];

const form = useForm({
    type: null as string | null,
    value: null as number | null,
    min_value: null as number | null,
    divisor: 100 as number | null,
    applies_from_year: null as number | null,
    applies_to_year: null as number | null,
    applies_from_month: null as number | null,
    applies_to_month: null as number | null,
    has_incentive_discount: false,
    has_interest: true,
    has_interest_discount: true,
    statute_id: null as number | null,
    filter_id: null as number | null,
    parent_rate_id: null as number | null,
});
</script>

<template>
    <Layout title="Crear Tarifa Predial">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <form class="px-3" @submit.prevent="form.post(route(routePrefix + '.store'))">
            <div class="row g-3 mb-3">
                <div class="col-12 col-sm-auto">
                    <label class="form-label form-label-sm mb-1" for="statute-id">Estatuto</label>
                    <select id="statute-id" class="form-select form-select-sm" v-model="form.statute_id" required>
                        <option :value="null" disabled>Seleccionar estatuto</option>
                        <option v-for="statute in statutes" :key="statute.id" :value="statute.id">{{ statute.name }}</option>
                    </select>
                </div>

                <div class="col-12 col-sm-auto">
                    <label class="form-label form-label-sm mb-1" for="type">Tipo</label>
                    <select id="type" class="form-select form-select-sm" v-model="form.type" required>
                        <option :value="null" disabled>Seleccionar tipo</option>
                        <option v-for="opt in rateTypeOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </select>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <FilterField id="value" v-model="form.value" label="Valor" type="number"></FilterField>
                <FilterField id="min-value" v-model="form.min_value" label="Valor mínimo" type="number"></FilterField>
                <FilterField id="divisor" v-model="form.divisor" label="Divisor" type="number"></FilterField>
            </div>

            <div class="row g-3 mb-3">
                <FilterField id="applies-from-year" v-model="form.applies_from_year" label="Vigencia inicial (año)" type="number"></FilterField>
                <FilterField id="applies-to-year" v-model="form.applies_to_year" label="Vigencia final (año)" type="number"></FilterField>
                <FilterField id="applies-from-month" v-model="form.applies_from_month" label="Vigencia inicial (mes)" type="number"></FilterField>
                <FilterField id="applies-to-month" v-model="form.applies_to_month" label="Vigencia final (mes)" type="number"></FilterField>
            </div>

            <div v-if="rateFilters.length > 0" class="row g-3 mb-3">
                <div class="col-12 col-sm-auto">
                    <label class="form-label form-label-sm mb-1" for="filter-id">Filtro (opcional)</label>
                    <select id="filter-id" class="form-select form-select-sm" v-model="form.filter_id">
                        <option :value="null">Sin filtro</option>
                        <option v-for="rf in rateFilters" :key="rf.id" :value="rf.id">{{ rf.type }}</option>
                    </select>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-auto">
                    <div class="form-check">
                        <input id="has-incentive-discount" class="form-check-input" type="checkbox" v-model="form.has_incentive_discount">
                        <label class="form-check-label" for="has-incentive-discount">Descuento incentivo</label>
                    </div>
                </div>
                <div class="col-auto">
                    <div class="form-check">
                        <input id="has-interest" class="form-check-input" type="checkbox" v-model="form.has_interest">
                        <label class="form-check-label" for="has-interest">Aplica interés</label>
                    </div>
                </div>
                <div class="col-auto">
                    <div class="form-check">
                        <input id="has-interest-discount" class="form-check-input" type="checkbox" v-model="form.has_interest_discount">
                        <label class="form-check-label" for="has-interest-discount">Descuento de interés</label>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Crear</button>
        </form>
    </Layout>
</template>
