<script setup lang="ts">
// Floating WhatsApp button, bottom-right on every Site page. It opens a chat
// with the first active WhatsApp number from the Admin ("Teléfonos de
// soporte"), with a greeting already typed. Not shown when there is none.
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import WhatsappIcon from '@/site/components/icons/WhatsappIcon.vue';
import type { SitePageProps } from '@/site/types/SitePageProps';

const page = usePage<SitePageProps>();
const phone = computed(() => page.props.supportPhones?.find((p) => p.isWhatsapp));
</script>

<template>
    <a v-if="phone" :href="phone.href"
       target="_blank" rel="noopener nofollow"
       aria-label="Escríbenos por WhatsApp"
       title="Escríbenos por WhatsApp"
       data-whatsapp-float
       class="group fixed bottom-5 right-5 z-30 flex items-center rounded-full bg-[#25D366] p-3.5 text-white shadow-lg shadow-emerald-900/20 transition hover:bg-[#1ebe5b] hover:shadow-xl focus:outline-none focus-visible:ring-4 focus-visible:ring-emerald-300 sm:bottom-6 sm:right-6">
        <span class="absolute inset-0 -z-10 animate-[ping_3s_cubic-bezier(0,0,0.2,1)_infinite] rounded-full bg-[#25D366] opacity-40"></span>
        <WhatsappIcon class="h-7 w-7" />
        <!-- Desktop: the label slides out on hover. -->
        <span class="hidden max-w-0 overflow-hidden whitespace-nowrap text-sm font-semibold transition-all duration-300 group-hover:ml-2 group-hover:max-w-40 group-hover:pr-1 group-focus-visible:ml-2 group-focus-visible:max-w-40 group-focus-visible:pr-1 sm:inline">Escríbenos</span>
    </a>
</template>
