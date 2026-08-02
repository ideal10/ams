<script setup lang="ts">
defineProps<{ title?: string; icon?: string }>();
</script>

<template>
    <div class="card-pub h-100">
        <div v-if="title || $slots.header || $slots.actions" class="d-flex align-items-center gap-2 mb-3 pb-2" style="border-bottom: 1px solid var(--priv-slate-100);">
            <i v-if="icon" :class="`bi bi-${icon}`" style="font-size: 1rem; color: var(--priv-emerald-700);"></i>
            <div class="flex-grow-1">
                <h5 v-if="title" class="heading-card">{{ title }}</h5>
                <slot name="header" />
            </div>
            <slot name="actions" />
        </div>
        <slot />
    </div>
</template>
