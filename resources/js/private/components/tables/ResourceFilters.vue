<script setup lang="ts">
import PageToolbar from '@/private/components/layout/PageToolbar.vue';

defineProps<{ id?: string }>();
</script>

<template>
    <PageToolbar :id="id ?? 'filters'">
        <slot></slot>
    </PageToolbar>
</template>
