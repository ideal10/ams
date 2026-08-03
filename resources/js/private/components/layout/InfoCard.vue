<script setup lang="ts">
defineProps<{ title?: string; icon?: string }>();
</script>

<template>
    <div class="card-pub h-100">
        <div v-if="title || $slots.header || $slots.actions" class="info-card__head">
            <i v-if="icon" :class="`bi bi-${icon} info-card__icon`"></i>
            <div class="flex-grow-1">
                <h5 v-if="title" class="heading-card">{{ title }}</h5>
                <slot name="header" />
            </div>
            <slot name="actions" />
        </div>
        <slot />
    </div>
</template>
