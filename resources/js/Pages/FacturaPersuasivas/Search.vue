<script setup>
import Layout from '~Layouts/Private.vue'
import SearchPredio from '~Components/SearchPredio.vue'
import { router, Link } from '@inertiajs/vue3'

const title = 'Consultar Predio - Factura Predial'

defineProps({ predios: Array })
</script>

<template>
    <Layout :title="title">
        <main class="p-4 pt-20 text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>
            
            <div class="flex justify-end">
                <Link :href="route('facturas_persuasivas.index')" class="text-white text-lg bg-gradient-to-r from-blue-400 via-blue-500 to-blue-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-blue-300 dark:focus:ring-blue-800 font-medium rounded-lg px-10 py-2.5 text-center flex flex-row gap-3 items-center justify-center cursor-pointer">
                    Ver Listado de facturas persuasivas
                    <svg class="w-6 h-6 pointer-events-none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 14v4.833A1.166 1.166 0 0 1 16.833 20H5.167A1.167 1.167 0 0 1 4 18.833V7.167A1.166 1.166 0 0 1 5.167 6h4.618m4.447-2H20v5.768m-7.889 2.121 7.778-7.778"/>
                    </svg>
                </Link>
            </div>
            
            <section class="border-t-2 mt-2 pt-6">
                <SearchPredio :href="route('facturas_persuasivas.create')" :predios="predios" />
            </section>
        </main>
    </Layout>
</template>
