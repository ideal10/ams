<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Footer from '@/site/components/Footer.vue';
import Navbar from '@/site/components/Navbar.vue';
import WhatsappFloat from '@/site/components/WhatsappFloat.vue';
import { initReveal } from '@/site/lib/reveal';

// Every Site page: navbar, content, footer and the floating WhatsApp button.
// Mounted again on each visit, so the scroll reveal runs on the new page's
// content.
const root = ref<HTMLElement | null>(null);
let stopReveal = (): void => {};

onMounted(() => (stopReveal = initReveal(root.value ?? document)));
onBeforeUnmount(() => stopReveal());
</script>

<template>
    <div ref="root">
        <!-- Printing a page (e.g. the data policy) prints only its content. -->
        <div class="print:hidden"><Navbar /></div>

        <main class="min-h-screen print:min-h-0">
            <slot />
        </main>

        <div class="print:hidden">
            <Footer />
            <WhatsappFloat />
        </div>
    </div>
</template>
