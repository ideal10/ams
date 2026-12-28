<script setup lang="ts">
/** A column for the blocks of a page, spaced like the stylebook's pages. `fluid` is kept for old callers: the page is always as wide as its frame. */
defineProps<{
    fluid?: boolean;
}>();
</script>

<template>
    <div class="flex min-w-0 flex-col gap-3">
        <slot></slot>
    </div>
</template>
