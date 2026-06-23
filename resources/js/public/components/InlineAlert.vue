<script setup lang="ts">
type Variant = 'danger' | 'warning' | 'info' | 'secondary' | 'success';

defineProps<{ message?: string; variant?: Variant }>();
</script>

<template>
    <div class="alert" :class="`alert-${variant ?? 'info'}`" role="alert">
        <slot>{{ message }}</slot>
    </div>
</template>
