<script setup lang="ts">
withDefaults(defineProps<{
    title?: string;
    message?: string;
}>(), {
    title: 'Operación exitosa',
});
</script>

<template>
    <div class="border rounded border-success-subtle bg-success-subtle p-4 text-center">
        <p class="mb-1 fw-semibold text-success">{{ title }}</p>
        <p v-if="message" class="mb-0 small text-muted">{{ message }}</p>

        <div v-if="$slots.action" class="mt-3">
            <slot name="action"></slot>
        </div>
    </div>
</template>
