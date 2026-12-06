<script setup lang="ts">
withDefaults(defineProps<{
    title?: string;
    message?: string;
}>(), {
    title: 'Ocurrió un error',
});
</script>

<template>
    <div class="error-state">
        <div class="error-state__ring">
            <i class="bi bi-exclamation-triangle"></i>
        </div>
        <p class="error-state__title">{{ title }}</p>
        <p v-if="message" class="error-state__message">{{ message }}</p>
        <div v-if="$slots.action" class="mt-3">
            <slot name="action"></slot>
        </div>
    </div>
</template>

<style scoped lang="scss">
.error-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 2rem 1.5rem;
    gap: 0.4rem;
    border-radius: 10px;
    background: #fef2f2;
    border: 1px solid #fecaca;
}

.error-state__ring {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid #fecaca;
    color: #b91c1c;
    font-size: 1.15rem;
    margin-bottom: 0.4rem;
}

.error-state__title {
    font-size: 0.9375rem;
    font-weight: 700;
    color: #b91c1c;
    margin: 0;
}

.error-state__message {
    font-size: 0.875rem;
    color: var(--priv-slate-500);
    margin: 0;
    max-width: 26rem;
}
</style>
