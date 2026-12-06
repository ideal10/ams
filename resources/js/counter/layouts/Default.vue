<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Navbar from '@/counter/components/Navbar.vue';
import Footer from '@/counter/components/Footer.vue';
import InlineAlert from '@/counter/components/InlineAlert.vue';
import { useTenant } from '@/shared/composables/useTenant';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';
import type { Tenant } from '@/shared/types/models/Tenant';

const tenant = useTenant() as Tenant;
const flash = useFlashMessages();

defineProps<{ title?: string }>();
</script>

<template>
    <Head :title="title ? `${title} - ${tenant.name}` : tenant.name">
        <slot name="head"></slot>
    </Head>

    <div class="d-flex flex-column h-100 w-100">
        <Navbar></Navbar>

        <main class="flex-grow-1 overflow-x-hidden overflow-y-auto d-flex flex-column" scroll-region="">
            <div v-if="flash.error || flash.warning || flash.success || flash.info" class="container-fluid px-3 pt-3">
                <InlineAlert v-if="flash.error" variant="danger" :message="flash.error" />
                <InlineAlert v-if="flash.warning" variant="warning" :message="flash.warning" />
                <InlineAlert v-if="flash.success" variant="success" :message="flash.success" />
                <InlineAlert v-if="flash.info" :message="flash.info" />
            </div>

            <div class="flex-grow-1">
                <slot></slot>
            </div>

            <Footer></Footer>
        </main>
    </div>
</template>
