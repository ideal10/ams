<script setup lang="ts">
defineProps<{
    title: string;
    message?: string;
    icon?: string;
}>();
</script>

<template>
    <div class="empty-state">
        <div class="empty-state__ring">
            <i :class="`bi bi-${icon ?? 'inbox'}`"></i>
        </div>
        <p class="empty-state__title">{{ title }}</p>
        <p v-if="message" class="empty-state__message">{{ message }}</p>
        <div v-if="$slots.action" class="mt-3">
            <slot name="action"></slot>
        </div>
    </div>
</template>

<style scoped lang="scss">
.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 2.5rem 1.5rem;
    gap: 0.4rem;
}

.empty-state__ring {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3rem;
    height: 3rem;
    border-radius: 999px;
    background: var(--priv-slate-50);
    border: 1px solid var(--priv-border);
    color: var(--priv-slate-400);
    font-size: 1.25rem;
    margin-bottom: 0.5rem;
}

.empty-state__title {
    font-size: 0.9375rem;
    font-weight: 700;
    color: var(--priv-slate-900);
    margin: 0;
}

.empty-state__message {
    font-size: 0.875rem;
    color: var(--priv-slate-500);
    margin: 0;
    max-width: 26rem;
}
</style>
