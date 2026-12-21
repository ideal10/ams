<script setup lang="ts">
defineProps<{ label: string }>();
</script>

<template>
    <dt class="tw:text-sm tw:text-slate-500">{{ label }}</dt>
    <dd class="tw:text-sm tw:text-slate-900"><slot /></dd>
</template>
