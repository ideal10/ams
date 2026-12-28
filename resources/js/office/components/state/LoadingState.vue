<script setup lang="ts">
import { UiSkeleton } from '@ideal10/stylebook';

/** Placeholder rows for what is still loading (a deferred prop). */
withDefaults(defineProps<{
    message?: string;
    rows?: number;
}>(), {
    rows: 3,
});
</script>

<template>
    <div class="flex flex-col gap-2 py-2" aria-busy="true" aria-live="polite">
        <p v-if="message" class="text-note text-muted">{{ message }}</p>

        <UiSkeleton v-for="i in rows" :key="i" height="1.75rem"></UiSkeleton>
    </div>
</template>
