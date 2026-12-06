<script setup lang="ts">
import PageToolbar from '@/office/components/layout/PageToolbar.vue';

defineProps<{ id?: string }>();
</script>

<template>
    <PageToolbar :id="id ?? 'filters'">
        <slot></slot>
    </PageToolbar>
</template>
