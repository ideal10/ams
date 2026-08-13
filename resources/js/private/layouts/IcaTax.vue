<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import IcaTaxNav from '@/private/components/navbars/IcaTaxNav.vue';

defineProps<{ title?: string }>();
</script>

<template>
    <Layout :title="title">
        <template #head>
            <slot name="head"></slot>
        </template>

        <template #nav>
            <IcaTaxNav></IcaTaxNav>
        </template>

        <template #actions>
            <slot name="actions"></slot>
        </template>

        <slot></slot>
    </Layout>
</template>
