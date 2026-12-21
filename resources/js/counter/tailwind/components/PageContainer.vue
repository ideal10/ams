<script setup lang="ts">
defineProps<{ narrow?: boolean }>();
</script>

<template>
    <div class="tw:mx-auto tw:w-full tw:px-4 tw:py-6 tw:sm:px-6 tw:lg:px-8" :class="narrow ? 'tw:max-w-2xl' : 'tw:max-w-7xl'">
        <slot />
    </div>
</template>
