<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ title?: string }>();
</script>

<template>
    <main class="d-flex flex-nowrap">
        <Head :title="title ? `${title} - FinancieroAMS Admin` : 'FinancieroAMS Admin'">
            <slot name="head"></slot>
        </Head>

        <div class="d-flex flex-column flex-shrink-0 p-3 bg-body-tertiary" style="width: 280px;">
            <div class="d-flex align-items-center mb-3 mb-md-0 me-md-auto text-decoration-none">
                <span class="fs-4">FinancieroAMS<br>Admin</span>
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
        </div>

        <section class="w-100">
            <div class="p-4">
                <h2 v-if="title">{{ title }}</h2>

                <hr v-if="title">

                <slot></slot>
            </div>
        </section>
    </main>
</template>
