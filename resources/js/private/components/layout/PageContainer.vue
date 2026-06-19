<script setup lang="ts">
defineProps<{
    fluid?: boolean;
}>();
</script>

<template>
    <div :class="fluid ? 'px-3' : 'container-fluid px-3'">
        <slot></slot>
    </div>
</template>
