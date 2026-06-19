<script setup lang="ts">
defineProps<{
    title: string;
    subtitle?: string;
}>();
</script>

<template>
    <div class="px-3 pt-3 pb-2">
        <h1 class="org-title mb-0">{{ title }}</h1>
        <p v-if="subtitle" class="text-muted small mb-0 mt-1">{{ subtitle }}</p>
        <slot></slot>
    </div>
</template>
