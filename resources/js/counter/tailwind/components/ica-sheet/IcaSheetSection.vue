<script setup lang="ts">
defineProps<{ title: string }>();
</script>

<template>
    <section class="ica-section" :aria-label="title">
        <h2 class="ica-section__title"><span>{{ title }}</span></h2>
        <div class="ica-section__rows">
            <slot />
        </div>
    </section>
</template>
