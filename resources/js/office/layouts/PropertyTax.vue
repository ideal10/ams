<script setup lang="ts">
import Layout from '@/office/layouts/Default.vue';

withDefaults(defineProps<{ title?: string; showTitle?: boolean }>(), { showTitle: true });
</script>

<template>
    <Layout :title="title" :show-title="showTitle">
        <template #head>
            <slot name="head"></slot>
        </template>

        <template #actions>
            <slot name="actions"></slot>
        </template>

        <slot></slot>
    </Layout>
</template>
