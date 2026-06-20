<script setup lang="ts">
withDefaults(defineProps<{
    title?: string;
    message?: string;
}>(), {
    title: 'Ocurrió un error',
});
</script>

<template>
    <div class="border rounded border-danger-subtle bg-danger-subtle p-4 text-center">
        <p class="mb-1 fw-semibold text-danger">{{ title }}</p>
        <p v-if="message" class="mb-0 small text-muted">{{ message }}</p>

        <div v-if="$slots.action" class="mt-3">
            <slot name="action"></slot>
        </div>
    </div>
</template>
