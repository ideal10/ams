<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';
import FilterField from '@/private/components/FilterField.vue';

const routePrefix = 'private.treasury.property_tax_settings.property_types';

const form = useForm({
    name: null,
    code: null
});
</script>

<template>
    <Layout title="Crear tipo de predio">
        <form class="px-3" @submit.prevent="form.post(route(routePrefix + '.store'))">
            <div class="row g-3 mb-3">
                <FilterField id="name" v-model="form.name" label="Nombre"></FilterField>
                <FilterField id="code" v-model="form.code" label="Código"></FilterField>
            </div>

            <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">Crear</button>
        </form>
    </Layout>
</template>
