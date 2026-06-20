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
        <p v-if="message" class="text-muted small mb-2">{{ message }}</p>

        <div v-for="i in rows" :key="i" class="placeholder-glow mb-2">
            <span class="placeholder col-12 rounded" style="height: 2rem;"></span>
        </div>
    </div>
</template>
