<script setup lang="ts">
type Feature = { icon: string; title: string; description: string };

defineProps<{ features: Feature[] }>();
</script>

<template>
    <div class="row g-4 row-cols-1 row-cols-md-3">
        <div v-for="feature in features" :key="feature.title" class="col">
            <div class="card-pub group h-100">
                <span class="icon-tile icon-tile-hover mb-3">
                    <i :class="`bi bi-${feature.icon}`"></i>
                </span>
                <h3 class="heading-card mb-2">{{ feature.title }}</h3>
                <p class="mb-0 text-muted-pub" style="font-size: 0.95rem;">{{ feature.description }}</p>
            </div>
        </div>
    </div>
</template>
