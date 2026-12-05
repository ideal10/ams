<script setup lang="ts">
// A `class` replaces the default size instead of adding to it.
defineOptions({ inheritAttrs: false });
</script>

<template>
    <svg :class="$attrs.class ?? 'h-4 w-4'" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
</template>
