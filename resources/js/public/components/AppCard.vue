<script setup lang="ts">
defineProps<{ title?: string; icon?: string }>();
</script>

<template>
    <div class="card-pub">
        <div v-if="title || $slots.header" class="d-flex align-items-center gap-3 mb-3">
            <span v-if="icon" class="icon-tile">
                <i :class="`bi bi-${icon}`"></i>
            </span>
            <div class="flex-grow-1">
                <h5 v-if="title" class="heading-card mb-0">{{ title }}</h5>
                <slot name="header" />
            </div>
            <slot name="actions" />
        </div>
        <slot />
    </div>
</template>
