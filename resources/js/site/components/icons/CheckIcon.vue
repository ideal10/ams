<script setup lang="ts">
// A `class` replaces the default size instead of adding to it.
defineOptions({ inheritAttrs: false });
</script>

<template>
    <svg :class="$attrs.class ?? 'h-4 w-4 text-emerald-500'" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
</template>
