<script setup>
import Layout from '@/organization/layouts/Default.vue'
import { useForm } from '@inertiajs/vue3'

const routePrefix = 'org.treasury.property_tax_settings.property_types';

const props = defineProps({ propertyType: Object })
const form = useForm({
    name: props.propertyType.name,
    code: props.propertyType.code
})
</script>

<template>
    <Layout title="Editar Tipo Predio">
        <form @submit.prevent="form.put(route(routePrefix + '.update', propertyType.id))" class="max-w-sm mx-auto">
            <div class="mb-5">
                <label for="name" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Nombre</label>
                <input v-model="form.name" type="text" id="name" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
            </div>

            <div class="mb-5">
                <label for="code" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Código</label>
                <input v-model="form.code" type="text" id="code" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
            </div>

            <button type="submit" class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm w-full sm:w-auto px-5 py-2.5 text-center dark:bg-blue-600 dark:hover:bg-blue-700 dark:focus:ring-blue-800">Guardar</button>
        </form>
    </Layout>
</template>
