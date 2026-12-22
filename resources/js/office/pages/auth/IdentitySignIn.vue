<script setup lang="ts">
/**
 * Office sign-in while the entity signs in through IDEAL.10: no username or
 * password form, only the link to the issuer (a full page visit, not an
 * Inertia one, since it leaves this host). Tailwind utilities and the
 * stylebook.
 */
import { Head, usePage } from '@inertiajs/vue3';
import { UiButton, UiIcon } from '@ideal10/stylebook';
import FlashMessages from '@/office/components/state/FlashMessages.vue';
import type { SharedPageProps } from '@/shared/types/SharedPageProps';

defineProps<{
    signInUrl: string;
    entityLogoUrl: string | null;
}>();

const page = usePage<SharedPageProps>();
const entityName = page.props.entity?.name ?? 'AMS';
</script>

<template>
    <Head :title="`Ingresar · ${entityName}`"></Head>

    <div class="flex min-h-screen items-center justify-center bg-page px-4 py-10">
        <main class="flex w-full max-w-md flex-col items-center gap-5 rounded-panel bg-surface px-8 py-10 text-center text-copy shadow-card">
            <img v-if="entityLogoUrl" :src="entityLogoUrl" :alt="entityName" class="size-22 rounded-panel object-contain p-2">
            <span v-else class="flex size-22 items-center justify-center rounded-panel bg-primary-soft text-primary">
                <UiIcon name="building" class="size-9"></UiIcon>
            </span>

            <div>
                <p class="m-0 text-note font-bold tracking-widest text-primary uppercase">AMS</p>
                <h1 class="m-0 mt-1.5 text-xl font-bold">{{ entityName }}</h1>
            </div>

            <p class="m-0 max-w-xs text-muted">Esta entidad ingresa con su cuenta IDEAL.10.</p>

            <FlashMessages></FlashMessages>

            <UiButton as="a" variant="primary" size="lg" icon="login" :href="signInUrl" label="Ingresar con IDEAL.10"></UiButton>
        </main>
    </div>
</template>
