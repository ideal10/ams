<script setup>
    import Layout from '~Layouts/Private.vue'
    import Table from '~Components/Table.vue'

    const props = defineProps({ errors: Object, resoluciones: Object })
    const title = 'Resoluciones que se actualizaron IGAC'
</script>

<template>
    <Layout :title="title">
        <main class="p-4 pt-20 mx-auto text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>
        </main>
    </Layout>
</template>
