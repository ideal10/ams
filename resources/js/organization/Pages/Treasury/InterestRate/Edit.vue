<script setup>
import Layout from '@/organization/Layouts/Default.vue';
import { useForm } from '@inertiajs/vue3';

const routePrefix = 'org.treasury.interest_rates';
</script>

<template>
    <Layout title="Editar Tasa de Interés">
        <form @submit.prevent="form.put(route(routePrefix + '.update', props.interes.id))">

            <button type="submit" class="">Guardar</button>
        </form>
    </Layout>
</template>
