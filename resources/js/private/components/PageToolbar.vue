<script setup lang="ts">
// Canonical location: @/private/components/layout/PageToolbar — pages will migrate imports in Phase 9.
defineProps<{
    id?: string;
}>();
</script>

<template>
    <div :id="id" class="px-3 py-2">
        <div class="d-flex flex-column flex-lg-row align-items-lg-end justify-content-between gap-2">
            <div v-if="$slots.default" class="row g-2 align-items-end">
                <slot></slot>
            </div>

            <div v-if="$slots.actions" class="d-flex gap-2">
                <slot name="actions"></slot>
            </div>
        </div>
    </div>
</template>
