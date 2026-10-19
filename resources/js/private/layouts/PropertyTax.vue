<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';

defineProps<{ title?: string }>();
</script>

<template>
    <Layout :title="title">
        <template #head>
            <slot name="head"></slot>
        </template>

        <template #actions>
            <slot name="actions"></slot>
        </template>

        <slot></slot>
    </Layout>
</template>
