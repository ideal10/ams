<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useAppName } from '@/shared/composables/useAppName';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';

const appName = useAppName();
const page = usePage<PrivatePageProps>();
const isEmbedded = useIsEmbedded();

const user = page.props.auth.user;

const logoutUrl = '/private/logout';
</script>

<template>
    <nav class="priv-navbar">
        <div class="priv-navbar__left">
            <span v-if="!isEmbedded" class="priv-navbar__brand">
                <span class="priv-navbar__mark">A</span>
                <span class="priv-navbar__name">{{ appName }}</span>
            </span>

            <ul class="priv-navbar__nav">
                <slot name="nav"></slot>
            </ul>
        </div>

        <div v-if="!isEmbedded" class="priv-navbar__right">
            <span v-if="user?.name" class="priv-navbar__user">{{ user.name }}</span>
            <Link
                :href="logoutUrl"
                method="post"
                as="button"
                class="btn btn-sm btn-outline-secondary"
            >Cerrar sesión</Link>
        </div>
    </nav>
</template>
