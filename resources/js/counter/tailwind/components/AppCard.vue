<script setup lang="ts">
defineProps<{ title?: string; icon?: string }>();
</script>

<template>
    <div class="ct-card">
        <div v-if="title || $slots.header || $slots.actions" class="tw:mb-4 tw:flex tw:items-center tw:gap-2 tw:border-b tw:border-slate-100 tw:pb-3">
            <i v-if="icon" :class="`bi bi-${icon}`" class="tw:text-base tw:text-emerald-600"></i>
            <div class="tw:min-w-0 tw:flex-1">
                <h2 v-if="title" class="ct-heading-card">{{ title }}</h2>
                <slot name="header" />
            </div>
            <slot name="actions" />
        </div>
        <slot />
    </div>
</template>
