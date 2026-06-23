<script setup lang="ts">
defineProps<{ label: string }>();
</script>

<template>
    <dt class="col-sm-5 text-muted fw-normal">{{ label }}</dt>
    <dd class="col-sm-7 mb-2"><slot /></dd>
</template>
