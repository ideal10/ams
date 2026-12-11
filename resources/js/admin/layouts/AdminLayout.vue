<script setup lang="ts">
/**
 * The panel's shell: sidebar (adminNav), top bar (page heading + user menu),
 * flash messages and content. Below lg the sidebar is an off-canvas drawer:
 * the hamburger opens it; the backdrop, the close button, Escape and any
 * visit close it.
 *
 * Pages put their heading in the `header` slot (PageHeader). `title` and the
 * `actions` slot are for the pages not rewritten yet: `title` becomes the
 * heading, and `actions` sits above the content.
 */
import { Link, router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { destroy as logout } from '@/actions/App/Http/Controllers/Auth/AuthenticatedSessionController';
import { edit as profileEdit } from '@/actions/App/Http/Controllers/ProfileController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import ChangeTemporaryPasswordModal from '@/admin/components/ChangeTemporaryPasswordModal.vue';
import Dropdown from '@/admin/components/Dropdown.vue';
import DropdownLink from '@/admin/components/DropdownLink.vue';
import Flash from '@/admin/components/Flash.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import TemporaryPasswordModal from '@/admin/components/TemporaryPasswordModal.vue';
import { lockScroll, unlockScroll } from '@/admin/lib/scroll-lock';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';
import HamburgerIcon from '@/shared/ideal10/icons/HamburgerIcon.vue';

defineProps<{ title?: string }>();

const page = usePage<AdminPageProps>();
const menu = ref(false);

watch(menu, (open) => (open ? lockScroll() : unlockScroll()));

function onKey(e: KeyboardEvent): void {
    if (e.key === 'Escape') {
        menu.value = false;
    }
}

let stopNavigate: (() => void) | undefined;
onMounted(() => {
    document.addEventListener('keydown', onKey);
    stopNavigate = router.on('navigate', () => (menu.value = false));
});
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    stopNavigate?.();
    unlockScroll();
});
</script>

<template>
    <div class="admin-shell">
        <aside id="admin-sidebar" class="admin-sidebar" :data-open="menu ? '' : undefined" :aria-label="__('Menú de administración')" tabindex="-1">
            <div class="flex h-full flex-col overflow-y-auto px-3 py-4">
                <div class="mb-6 flex items-center justify-between gap-2 px-2">
                    <Link :href="page.props.adminNav?.home.href ?? '/admin'" class="flex items-center" :aria-label="__('Inicio del panel')">
                        <!-- Same clover + name logo as the Site's header. -->
                        <img src="/assets/img/logo/ideal10-horizontal.svg" alt="IDEAL.10" class="h-10 w-auto">
                    </Link>
                    <button type="button" class="btn-icon lg:hidden" @click="menu = false">
                        <span class="sr-only">{{ __('Cerrar menú') }}</span>
                        <svg class="h-5 w-5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <nav v-if="page.props.adminNav" class="flex flex-1 flex-col gap-6">
                    <Link :href="page.props.adminNav.home.href" :class="page.props.adminNav.home.active ? 'admin-sidebar-link-active' : 'admin-sidebar-link'">
                        <AdminIcon name="home" class="h-5 w-5 shrink-0" />
                        {{ __('Inicio') }}
                    </Link>

                    <div v-for="group in page.props.adminNav.groups" :key="group.label">
                        <p class="admin-sidebar-group-label mb-2">{{ group.label }}</p>
                        <div class="space-y-1">
                            <template v-for="item in group.items" :key="item.href">
                                <!-- Pulse is not an Inertia page: a full page load. -->
                                <a v-if="item.external" :href="item.href" :class="item.active ? 'admin-sidebar-link-active' : 'admin-sidebar-link'">
                                    <AdminIcon :name="item.icon" class="h-5 w-5 shrink-0" />
                                    {{ item.label }}
                                </a>
                                <Link v-else :href="item.href" :class="item.active ? 'admin-sidebar-link-active' : 'admin-sidebar-link'">
                                    <AdminIcon :name="item.icon" class="h-5 w-5 shrink-0" />
                                    {{ item.label }}
                                    <span v-if="item.badge" class="ml-auto rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white" :title="__('Sin leer')">{{ item.badge }}</span>
                                </Link>
                            </template>
                        </div>
                    </div>
                </nav>
            </div>
        </aside>

        <Transition
            enter-active-class="transition ease-out duration-150"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-show="menu" class="admin-backdrop" aria-hidden="true" @click="menu = false"></div>
        </Transition>

        <div class="admin-main">
            <header class="admin-topbar">
                <button
                    type="button"
                    aria-controls="admin-sidebar"
                    :aria-expanded="menu ? 'true' : 'false'"
                    class="btn-icon lg:hidden"
                    @click="menu = true"
                >
                    <span class="sr-only">{{ __('Abrir menú') }}</span>
                    <HamburgerIcon class="h-5 w-5" />
                </button>

                <div class="min-w-0 flex-1">
                    <slot name="header">
                        <PageHeader v-if="title" :title="title" />
                    </slot>
                </div>

                <Dropdown align="right" width="48">
                    <template #trigger>
                        <button class="inline-flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 focus:outline-none">
                            {{ page.props.auth.user?.name }}
                            <AdminIcon name="chevron-down" class="h-4 w-4" />
                        </button>
                    </template>

                    <template #content>
                        <DropdownLink :href="profileEdit.url()">
                            {{ __('Profile') }}
                        </DropdownLink>
                        <DropdownLink :href="logout.url()" method="post" as="button">
                            {{ __('Log Out') }}
                        </DropdownLink>
                    </template>
                </Dropdown>
            </header>

            <main class="p-4 sm:p-6 lg:p-8">
                <Flash />

                <div v-if="$slots.actions" class="mb-4">
                    <slot name="actions" />
                </div>

                <slot />
            </main>
        </div>

        <TemporaryPasswordModal />
        <ChangeTemporaryPasswordModal />
    </div>
</template>
