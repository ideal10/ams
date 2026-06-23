<script setup lang="ts">
defineProps<{ title?: string }>();
</script>

<template>
    <div class="card shadow-sm">
        <div class="card-body">
            <h5 v-if="title" class="card-title mb-3">{{ title }}</h5>
            <slot />
        </div>
    </div>
</template>
