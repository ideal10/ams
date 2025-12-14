<script setup>
import Layout from '@/organization/layouts/Default.vue';
import { usePage, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
//import { FwbSelect } from 'flowbite-vue';

const page = usePage();
const errors = computed(() => page.props.errors);

const title = 'Crear Actualización IGAC';
const form = useForm({ type: 'r1', file: null });

defineProps({ types: Array });
</script>

<template>
    <Layout :title>
        <main class="p-4 pt-20 mx-auto text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>

            <section class="border-t-2 mt-2 pt-6">
                <form @submit.prevent="form.post(route('tesoreria.predial_igac_updates.store'))" class="max-w-lg mx-auto">
                    <label class="block mb-2 text-sm font-medium text-gray-900 dark:text-white" for="type">Tipo de archivo</label>
                    <FwbSelect v-model="form.type" :options="types" id="type" class="mb-5" required />
                    <p v-if="errors.type" class="-mt-3 mb-5 text-sm text-red-600 dark:text-red-500">{{ errors.type }}</p>

                    <label class="block mb-2 text-sm font-medium text-gray-900 dark:text-white" for="file">Subir archivo</label>
                    <input id="file" @input="form.file = $event.target.files[0]" type="file" class="block mb-5 w-full text-sm text-gray-900 border border-gray-300 rounded-lg cursor-pointer bg-gray-50 dark:text-gray-400 focus:outline-none dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400" required>
                    <p v-if="errors.file" class="-mt-3 mb-5 text-sm text-red-600 dark:text-red-500">{{ errors.file }}</p>

                    <button type="submit" :disabled="form.processing" class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm w-full sm:w-auto px-5 py-2.5 text-center dark:bg-blue-600 dark:hover:bg-blue-700 disabled:bg-gray-700 dark:focus:ring-blue-800">Subir</button>
                </form>
            </section>
        </main>
    </Layout>
</template>
