<script setup lang="ts">
defineProps<{ narrow?: boolean }>();
</script>

<template>
    <div class="container py-4" :style="narrow ? 'max-width: 640px;' : ''">
        <slot />
    </div>
</template>
