<script setup lang="ts">
// An icon from the catalog (App\Site\Support\Icons), drawn in the current
// text colour. The server sends the SVG's inner markup (`svg`); `class`
// replaces the default size.
defineOptions({ inheritAttrs: false });
withDefaults(defineProps<{ svg?: string }>(), { svg: '' });
</script>

<template>
    <svg :class="$attrs.class ?? 'h-5 w-5'" viewBox="0 0 24 24" fill="none" aria-hidden="true" v-html="svg"></svg>
</template>
