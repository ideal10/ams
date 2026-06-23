<script setup lang="ts">
type Feature = { icon: string; title: string; description: string };

defineProps<{ features: Feature[] }>();
</script>

<template>
    <div class="row g-4 py-5 row-cols-1 row-cols-lg-3">
        <div v-for="feature in features" :key="feature.title" class="col">
            <div class="feature-icon d-inline-flex align-items-center justify-content-center text-primary bg-gradient fs-2 mb-3">
                <i :class="`bi bi-${feature.icon}`" style="font-size: 3rem;"></i>
            </div>
            <h3 class="text-body-emphasis">{{ feature.title }}</h3>
            <p>{{ feature.description }}</p>
        </div>
    </div>
</template>
