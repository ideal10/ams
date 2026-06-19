<script setup lang="ts">
// Canonical location: @/private/components/state/EmptyState — pages will migrate imports in Phase 9.
defineProps<{
    title: string;
    message?: string;
}>();
</script>

<template>
    <div class="border rounded bg-light-subtle p-4 text-center text-muted">
        <p class="mb-1 fw-semibold text-body">{{ title }}</p>
        <p v-if="message" class="mb-0 small">{{ message }}</p>

        <div v-if="$slots.action" class="mt-3">
            <slot name="action"></slot>
        </div>
    </div>
</template>
