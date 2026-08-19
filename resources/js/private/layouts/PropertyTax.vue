<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import PropertyTaxNav from '@/private/components/navbars/PropertyTaxNav.vue';

defineProps<{ title?: string }>();
</script>

<template>
    <Layout :title="title">
        <template #head>
            <slot name="head"></slot>
        </template>

        <template #nav>
            <PropertyTaxNav></PropertyTaxNav>
        </template>

        <template #actions>
            <slot name="actions"></slot>
        </template>

        <slot></slot>
    </Layout>
</template>
