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

    <div class="h-100 overflow-x-hidden overflow-y-auto" scroll-region="">
        <Navbar></Navbar>

        <main class="d-flex flex-column w-100">
            <slot></slot>
        </main>

        <Footer></Footer>
    </div>
</template>
