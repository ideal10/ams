<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import FilterField from '@/private/components/FilterField.vue';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';

const routePrefix = 'private.treasury.property_tax_settings.property_types';

const props = defineProps<{ propertyType: PropertyType }>();
const form = useForm({
    name: props.propertyType.name,
    code: props.propertyType.code,
});
</script>

<template>
    <Layout title="Editar Tipo Predio">
        <form class="px-3" @submit.prevent="form.put(route(routePrefix + '.update', propertyType.id))">
            <div class="row g-3 mb-3">
                <FilterField id="name" v-model="form.name" label="Nombre"></FilterField>
                <FilterField id="code" v-model="form.code" label="Código"></FilterField>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Guardar</button>
        </form>
    </Layout>
</template>
