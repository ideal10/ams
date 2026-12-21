<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Navbar from '@/counter/tailwind/components/Navbar.vue';
import Footer from '@/counter/tailwind/components/Footer.vue';
import InlineAlert from '@/counter/tailwind/components/InlineAlert.vue';
import { useEntity } from '@/shared/composables/useEntity';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';

const entity = useEntity() as CurrentEntity;
const flash = useFlashMessages();

defineProps<{ title?: string }>();
</script>

<template>
    <Head :title="title ? `${title} - ${entity.name}` : entity.name">
        <slot name="head"></slot>
    </Head>

    <div class="tw:flex tw:h-full tw:w-full tw:flex-col">
        <Navbar />

        <main class="tw:flex tw:grow tw:flex-col tw:overflow-x-hidden tw:overflow-y-auto" scroll-region="">
            <div v-if="flash.error || flash.warning || flash.success || flash.info" class="tw:mx-auto tw:w-full tw:max-w-7xl tw:px-4 tw:pt-4 tw:sm:px-6 tw:lg:px-8">
                <InlineAlert v-if="flash.error" variant="danger" :message="flash.error" />
                <InlineAlert v-if="flash.warning" variant="warning" :message="flash.warning" />
                <InlineAlert v-if="flash.success" variant="success" :message="flash.success" />
                <InlineAlert v-if="flash.info" :message="flash.info" />
            </div>

            <div class="tw:grow">
                <slot />
            </div>

            <Footer />
        </main>
    </div>
</template>
