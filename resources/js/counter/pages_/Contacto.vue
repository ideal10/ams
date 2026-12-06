<template>
    <Layout :tenant="tenant">
        <FormContacto :tenant="tenant" class="xl:mt-36 md:mt-48 mx-auto container" />
    </Layout>
</template>

<script setup lang="ts">
    import Layout from './Layout.vue';
    import FormContacto from './Components/FormContacto.vue';
    defineProps({ tenant: Object });
</script>

<style scoped>

</style>
