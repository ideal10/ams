<script setup lang="ts">
defineProps<{
    title: string;
    eyebrow?: string;
    subtitle?: string;
}>();
</script>

<template>
    <div class="px-3 pt-3 pb-2">
        <p v-if="eyebrow" class="page-eyebrow mb-0">{{ eyebrow }}</p>
        <h1 class="org-title heading-page mb-0">{{ title }}</h1>
        <p v-if="subtitle" class="lead-priv mt-1 mb-0">{{ subtitle }}</p>
        <slot></slot>
    </div>
</template>
