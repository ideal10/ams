<script setup lang="ts">
import { useAppName } from '@/shared/composables/useAppName';
import { Head, Link } from '@inertiajs/vue3';
import { useAdminUser } from '../composables/useAdminUser';

const appName = useAppName();
const user = useAdminUser();
defineProps<{ title?: string }>();
</script>

<template>
    <Head :title="title ? `${title} - ${appName} Admin` : `${appName} Admin`">
        <slot name="head"></slot>
    </Head>

    <main class="d-flex flex-nowrap w-100 h-100 overflow-hidden">
        <section id="sidebar-nav" class="d-flex flex-column flex-shrink-0 p-3 bg-body-tertiary">
            <div class="d-flex align-items-center mb-3 mb-md-0 me-md-auto text-decoration-none">
                <span class="fs-4 text-center">{{ appName }}<br>Admin<br><span class="fs-6">User: {{ user?.name }}</span></span>
            </div>

            <hr>

            <ul class="nav nav-pills flex-column mb-auto">
                <!--
                <li>
                    <Link :href="route('admin.dashboard')" class="nav-link" :class="[$page.component === 'Dashboard' ? 'active' : 'link-body-emphasis']">
                        Dashboard
                    </Link>
                </li>

                <li>
                    <Link :href="route('admin.tenants.index')" class="nav-link link-body-emphasis">
                        Tenants
                    </Link>
                </li>
                -->

                <li>
                    <a href="/telescope" target="_blank" class="nav-link">
                        Laravel Telescope
                    </a>
                </li>

                <li>
                    <a href="/pulse" target="_blank" class="nav-link">
                        Laravel Pulse
                    </a>
                </li>

                <li>
                    <Link method="post" :href="route('admin.logout')" class="nav-link link-body-emphasis">
                        Log out
                    </Link>
                </li>
            </ul>
        </section>

        <div class="flex-grow-1 d-flex flex-column">
            <section id="actions" class="p-4 pb-0 mb-3">
                <slot name="actions"></slot>
            </section>

            <section id="content" class="overflow-y-scroll p-4 pt-0" scroll-region="">
                <div v-if="title">
                    <h2>{{ title }}</h2>

                    <hr>
                </div>

                <slot></slot>
            </section>
        </div>
    </main>
</template>
