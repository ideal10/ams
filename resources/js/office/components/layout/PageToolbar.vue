<script setup lang="ts">
/**
 * The filters of a listing (default slot, wrapping controls such as
 * `FilterField`) with its buttons at the end (`actions` slot), on a white card.
 * A listing that searches with Buscar and Limpiar uses the stylebook's
 * `UiFilters` instead.
 */
defineProps<{
    id?: string;
}>();
</script>

<template>
    <div :id="id" class="flex flex-col gap-2 rounded-panel bg-surface p-2 shadow-card lg:flex-row lg:items-end lg:justify-between">
        <div v-if="$slots.default" class="flex flex-wrap items-end gap-2">
            <slot></slot>
        </div>

        <div v-if="$slots.actions" class="flex flex-wrap gap-2">
            <slot name="actions"></slot>
        </div>
    </div>
</template>
