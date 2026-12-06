<script setup lang="ts">
defineProps<{ label: string; processing?: boolean }>();
</script>

<template>
    <button class="btn btn-primary w-100 btn-lg" type="submit" :disabled="processing">
        {{ label }}
    </button>
</template>
