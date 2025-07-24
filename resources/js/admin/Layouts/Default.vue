<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ title?: string }>();
</script>

<template>
    <Head :title="title ? `${title} - FinancieroAMS Admin` : 'FinancieroAMS Admin'">
        <slot name="head"></slot>
    </Head>

    <main class="d-flex flex-nowrap w-100 h-100 overflow-hidden">
        <section id="sidebar-nav" class="d-flex flex-column flex-shrink-0 p-3 bg-body-tertiary">
            <div class="d-flex align-items-center mb-3 mb-md-0 me-md-auto text-decoration-none">
                <span class="fs-4 text-center">FinancieroAMS<br>Admin</span>
            </div>

            <hr>

            <ul class="nav nav-pills flex-column mb-auto">
                <li>
                    <Link :href="route('admin.dashboard')" class="nav-link" :class="[$page.component === 'Dashboard' ? 'active' : 'link-body-emphasis']">
                        Dashboard
                    </Link>
                </li>

                <li>
                    <Link :href="route('admin.tenants.index')" class="nav-link" :class="[$page.component.startsWith('Tenants/') ? 'active' : 'link-body-emphasis']">
                        Tenants
                    </Link>
                </li>
            </ul>
        </section>

        <div class="flex-grow-1 d-flex flex-column p-4">
            <section id="actions" class="mb-3">
                <slot name="actions"></slot>
            </section>

            <section id="content" class="overflow-x-hidden overflow-y-auto" scroll-region="">
                <div v-if="title">
                    <h2>{{ title }}</h2>
                    <hr>
                </div>

                <slot></slot>
            </section>
        </div>
    </main>
</template>
