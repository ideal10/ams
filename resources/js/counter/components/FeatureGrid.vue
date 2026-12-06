<script setup lang="ts">
type Feature = { icon: string; title: string; description: string };

defineProps<{ features: Feature[] }>();
</script>

<template>
    <div class="row g-3 row-cols-1 row-cols-md-3">
        <div v-for="feature in features" :key="feature.title" class="col">
            <div class="card-pub h-100">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i :class="`bi bi-${feature.icon} text-accent`" style="font-size: 1rem;"></i>
                    <h3 class="heading-card">{{ feature.title }}</h3>
                </div>
                <p class="mb-0 text-muted-pub" style="font-size: 0.8125rem;">{{ feature.description }}</p>
            </div>
        </div>
    </div>
</template>
