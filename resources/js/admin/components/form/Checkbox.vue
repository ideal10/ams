<script setup lang="ts">
const model = defineModel<boolean | unknown[]>({ default: false });
</script>

<template>
    <input v-model="model" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
</template>
