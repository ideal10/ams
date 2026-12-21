<script setup lang="ts">
defineProps<{ label?: string }>();
</script>

<template>
    <span class="tw:flex tw:items-center tw:gap-2">
        <span class="tw:inline-block tw:size-4 tw:animate-spin tw:rounded-full tw:border-2 tw:border-emerald-600 tw:border-t-transparent" role="status" aria-hidden="true"></span>
        <span v-if="label" class="tw:text-sm tw:text-slate-500">{{ label }}</span>
    </span>
</template>
