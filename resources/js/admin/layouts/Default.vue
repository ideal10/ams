<script setup lang="ts">
import { useAppName } from '@/shared/composables/useAppName';
import { Head, Link, usePage } from '@inertiajs/vue3';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';
import { useAdminUser } from '../composables/useAdminUser';
import { index as entitiesIndex } from '@/actions/App/Http/Controllers/EntityController';
import { index as entityLevelsIndex } from '@/actions/App/Http/Controllers/EntityLevelController';
import { index as tenantsIndex } from '@/actions/App/Http/Controllers/TenantController';
import { index as epsIndex } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';
import { index as bridgeIndex } from '@/actions/App/Http/Controllers/FinancieroBridgeController';
import { index as commandRunsIndex } from '@/actions/App/Http/Controllers/AdminCommandRunController';
import { destroy as logout } from '@/actions/App/Http/Controllers/Auth/AuthenticatedSessionController';

const appName = useAppName();
const user = useAdminUser();
const page = usePage<AdminPageProps>();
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
                <li>
                    <Link :href="entitiesIndex()" class="nav-link link-body-emphasis">
                        Entidades
                    </Link>
                </li>

                <li>
                    <Link :href="entityLevelsIndex()" class="nav-link link-body-emphasis">
                        Niveles de entidad
                    </Link>
                </li>

                <li>
                    <Link :href="tenantsIndex()" class="nav-link link-body-emphasis">
                        Tenants
                    </Link>
                </li>

                <li>
                    <Link :href="epsIndex()" class="nav-link link-body-emphasis">
                        Electronic Payment Settings
                    </Link>
                </li>

                <li>
                    <Link :href="bridgeIndex()" class="nav-link link-body-emphasis">
                        Financiero Bridge
                    </Link>
                </li>

                <li v-if="page.props.commandRunnerAvailable">
                    <Link :href="commandRunsIndex()" class="nav-link link-body-emphasis">
                        Command Runner
                    </Link>
                </li>

                <li>
                    <a href="/admin/telescope" target="_blank" class="nav-link">
                        Laravel Telescope
                    </a>
                </li>

                <li>
                    <a :href="route('pulse')" target="_blank" class="nav-link">
                        Laravel Pulse
                    </a>
                </li>

                <li>
                    <Link :href="logout()" method="post" as="button" class="nav-link link-body-emphasis">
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
