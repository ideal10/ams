<script setup lang="ts">
defineProps<{
    title?: string;
    padded?: boolean;
}>();
</script>

<template>
    <section :class="padded !== false ? 'px-3 py-2' : ''">
        <h2 v-if="title" class="h6 text-muted fw-semibold mb-2">{{ title }}</h2>
        <slot></slot>
    </section>
</template>
