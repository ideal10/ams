<script setup lang="ts">
withDefaults(defineProps<{
    message?: string;
    rows?: number;
}>(), {
    rows: 3,
});
</script>

<template>
    <div class="px-3 py-2" aria-busy="true" aria-live="polite">
        <p v-if="message" class="text-muted-priv small mb-2">{{ message }}</p>

        <div v-for="i in rows" :key="i" class="loading-row mb-2">
            <div class="loading-shimmer rounded"></div>
        </div>
    </div>
</template>

<style scoped lang="scss">
.loading-row {
    height: 2rem;
}

.loading-shimmer {
    width: 100%;
    height: 100%;
    background: linear-gradient(
        90deg,
        var(--priv-slate-100) 25%,
        var(--priv-slate-50) 50%,
        var(--priv-slate-100) 75%
    );
    background-size: 200% 100%;
    animation: shimmer 1.4s ease-in-out infinite;
    border-radius: 6px;
}

@keyframes shimmer {
    0% { background-position: 200% 0; }
    100% { background-position: -200% 0; }
}
</style>
