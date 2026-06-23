<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Navbar from '@/public/components/Navbar.vue';
import Footer from '@/public/components/Footer.vue';
import { useTenant } from '@/shared/composables/useTenant';
import type { Tenant } from '@/shared/types/models/Tenant';

const tenant = useTenant() as Tenant;

defineProps<{ title?: string }>();
</script>

<template>
    <Head :title="title ? `${title} - ${tenant.name}` : tenant.name">
        <slot name="head"></slot>
    </Head>

    <div class="d-flex flex-column h-100 w-100">
        <Navbar></Navbar>

        <main class="flex-grow-1 overflow-x-hidden overflow-y-auto" scroll-region="">
            <slot></slot>

            <Footer></Footer>
        </main>
    </div>
</template>
