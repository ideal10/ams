<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';

const { property_types } = defineProps<{
    property_types: PropertyType[];
}>();

const form = useForm({
    name: '',
    from_consecutive: null as number | null,
    from_year: null as number | null,
    to_year: null as number | null,
    minimum_debt: null as number | null,
    maximum_debt: null as number | null,
    property_type_ids: [] as number[],
});

function submit() {
    form.post(store().url);
}

function togglePropertyType(id: number) {
    const idx = form.property_type_ids.indexOf(id);
    if (idx >= 0) {
        form.property_type_ids.splice(idx, 1);
    } else {
        form.property_type_ids.push(id);
    }
}
</script>

<template>
    <Layout title="Nueva Generación de Facturas Persuasivas">
        <template #actions>
            <ActionButtons enable-submit @submit="submit"></ActionButtons>
        </template>

        <form @submit.prevent="submit">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Nombre (opcional)</label>
                    <input v-model="form.name" type="text" class="form-control"
                        :class="{ 'is-invalid': form.errors.name }" placeholder="Ej: Facturas 2025">
                    <div v-if="form.errors.name" class="invalid-feedback">{{ form.errors.name }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Consecutivo inicial (opcional)</label>
                    <input v-model.number="form.from_consecutive" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.from_consecutive }" min="1" placeholder="1">
                    <div v-if="form.errors.from_consecutive" class="invalid-feedback">{{ form.errors.from_consecutive }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Vigencia desde</label>
                    <input v-model.number="form.from_year" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.from_year }" min="2000" max="2100">
                    <div v-if="form.errors.from_year" class="invalid-feedback">{{ form.errors.from_year }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Vigencia hasta</label>
                    <input v-model.number="form.to_year" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.to_year }" min="2000" max="2100">
                    <div v-if="form.errors.to_year" class="invalid-feedback">{{ form.errors.to_year }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Deuda mínima</label>
                    <input v-model.number="form.minimum_debt" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.minimum_debt }" min="0">
                    <div v-if="form.errors.minimum_debt" class="invalid-feedback">{{ form.errors.minimum_debt }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Deuda máxima</label>
                    <input v-model.number="form.maximum_debt" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.maximum_debt }" min="0">
                    <div v-if="form.errors.maximum_debt" class="invalid-feedback">{{ form.errors.maximum_debt }}</div>
                </div>

                <div class="col-12">
                    <label class="form-label">Tipos de predio (dejar vacío para todos)</label>
                    <div class="d-flex flex-wrap gap-2">
                        <div v-for="pt in property_types" :key="pt.id" class="form-check form-check-inline m-0">
                            <input class="form-check-input" type="checkbox" :id="`pt-${pt.id}`"
                                :value="pt.id" :checked="form.property_type_ids.includes(pt.id as number)"
                                @change="togglePropertyType(pt.id as number)">
                            <label class="form-check-label" :for="`pt-${pt.id}`">{{ pt.code }}</label>
                        </div>
                    </div>
                    <div v-if="form.errors.property_type_ids" class="text-danger small mt-1">
                        {{ form.errors.property_type_ids }}
                    </div>
                </div>
            </div>
        </form>
    </Layout>
</template>
