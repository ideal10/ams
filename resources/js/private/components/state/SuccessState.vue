<script setup lang="ts">
withDefaults(defineProps<{
    title?: string;
    message?: string;
}>(), {
    title: 'Operación exitosa',
});
</script>

<template>
    <div class="success-state">
        <div class="success-state__ring">
            <i class="bi bi-check-lg"></i>
        </div>
        <p class="success-state__title">{{ title }}</p>
        <p v-if="message" class="success-state__message">{{ message }}</p>
        <div v-if="$slots.action" class="mt-3">
            <slot name="action"></slot>
        </div>
    </div>
</template>

<style scoped lang="scss">
.success-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 2rem 1.5rem;
    gap: 0.4rem;
    border-radius: 10px;
    background: var(--priv-emerald-50);
    border: 1px solid var(--priv-emerald-200);
}

.success-state__ring {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 999px;
    background: var(--priv-surface);
    border: 1px solid var(--priv-emerald-200);
    color: var(--priv-emerald-700);
    font-size: 1.15rem;
    margin-bottom: 0.4rem;
}

.success-state__title {
    font-size: 0.9375rem;
    font-weight: 700;
    color: var(--priv-emerald-800);
    margin: 0;
}

.success-state__message {
    font-size: 0.875rem;
    color: var(--priv-slate-600);
    margin: 0;
    max-width: 26rem;
}
</style>
