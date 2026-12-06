<script setup lang="ts">
withDefaults(defineProps<{
    title?: string;
    cols?: number;
}>(), {
    cols: 3,
});
</script>

<template>
    <div class="px-3 mb-3">
        <h2 v-if="title" class="h6 text-muted fw-semibold mb-2">{{ title }}</h2>
        <div :class="['row', 'g-3', `row-cols-md-${cols}`]">
            <slot></slot>
        </div>
    </div>
</template>
