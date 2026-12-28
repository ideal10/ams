<script setup lang="ts">
/**
 * What a failed IDEAL.10 sign-in left: the login page itself goes straight to
 * the issuer, so this only says what happened and offers another try or
 * another account. The links are full page visits, not Inertia ones, since
 * they leave this host. Tailwind utilities and the stylebook.
 */
import { Head } from '@inertiajs/vue3';
import { UiButton } from '@ideal10/stylebook';
import FlashMessages from '@/office/components/state/FlashMessages.vue';

defineProps<{
    signInUrl: string;
    otherAccountUrl: string;
    forgotPasswordUrl: string;
}>();
</script>

<template>
    <Head title="No pudo ingresar · IDEAL.10"></Head>

    <div class="flex min-h-screen items-center justify-center bg-page px-4 py-10">
        <main class="flex w-full max-w-md flex-col gap-4 rounded-panel bg-surface p-8 text-copy shadow-card">
            <h1 class="m-0 text-xl font-bold">No pudo ingresar</h1>

            <FlashMessages></FlashMessages>

            <UiButton as="a" variant="primary" size="lg" block :href="signInUrl" label="Intentar de nuevo"></UiButton>

            <div class="flex flex-wrap justify-between gap-x-5 gap-y-2">
                <UiButton as="a" variant="link" :href="otherAccountUrl" label="Usar otra cuenta"></UiButton>
                <UiButton as="a" variant="link" :href="forgotPasswordUrl" label="¿Olvidó su contraseña?"></UiButton>
            </div>
        </main>
    </div>
</template>
