<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useAppName } from '@/shared/composables/useAppName';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import NavigationSearch from '@/private/components/navbars/NavigationSearch.vue';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';

const appName = useAppName();
const page = usePage<PrivatePageProps>();
const isEmbedded = useIsEmbedded();

const user = page.props.auth.user;
const currentModule = computed(() => page.props.navigation?.module ?? null);
const modules = computed(() => page.props.navigation?.modules ?? []);

const dashboardUrl = '/private';
const logoutUrl = '/private/logout';
</script>

<template>
    <nav class="priv-navbar" :class="{ 'priv-navbar--compact': isEmbedded }">
        <div class="priv-navbar__left">
            <template v-if="!isEmbedded">
                <Link :href="dashboardUrl" class="priv-navbar__brand" title="Inicio general">
                    <span class="priv-navbar__mark">A</span>
                    <span class="priv-navbar__name">{{ appName }}</span>
                </Link>

                <div v-if="modules.length" class="dropdown priv-navbar__modules">
                    <button
                        type="button"
                        class="priv-nav-btn priv-navbar__module-toggle dropdown-toggle"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <i :class="`bi bi-${currentModule?.icon ?? 'grid'}`"></i>
                        <span class="priv-navbar__module-label">{{ currentModule?.label ?? 'Módulos' }}</span>
                    </button>

                    <div class="dropdown-menu p-2">
                        <Link :href="dashboardUrl" class="dropdown-item px-1" :class="{ active: currentModule === null }">
                            <i class="bi bi-grid me-2"></i>Inicio general
                        </Link>
                        <hr class="dropdown-divider">
                        <Link
                            v-for="module in modules"
                            :key="module.key"
                            :href="module.href"
                            class="dropdown-item px-1"
                            :class="{ active: currentModule?.key === module.key }"
                        >
                            <i :class="`bi bi-${module.icon} me-2`"></i>{{ module.label }}
                        </Link>
                    </div>
                </div>
            </template>

            <slot name="nav"></slot>
        </div>

        <div class="priv-navbar__right">
            <NavigationSearch v-if="page.props.navigationIndex?.length"></NavigationSearch>

            <template v-if="!isEmbedded">
                <span v-if="user?.name" class="priv-navbar__user">{{ user.name }}</span>
                <Link
                    :href="logoutUrl"
                    method="post"
                    as="button"
                    class="btn btn-sm btn-outline-secondary"
                    title="Cerrar sesión"
                ><i class="bi bi-box-arrow-right priv-navbar__logout-icon"></i><span class="priv-navbar__logout-label">Cerrar sesión</span></Link>
            </template>
        </div>
    </nav>
</template>
