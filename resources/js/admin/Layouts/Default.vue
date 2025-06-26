<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

const emit = defineEmits(['create', 'save', 'search', 'upload', 'exportPdf', 'exportExcel']);

defineProps({
    title: { type: String, default: 'Dashboard' },
    enableCreate: { type: Boolean, default: true },
    enableSave: { type: Boolean, default: false },
    enableSearch: { type: Boolean, default: true },
    enableUpload: { type: Boolean, default: false },
    enableExportPdf: { type: Boolean, default: false },
    enableExportExcel: { type: Boolean, default: false },
    enableGoBack: { type: Boolean, default: false },
});
</script>

<template>
    <Head :title="title + ' - Admin FinancieroAMS'"></Head>

    <main class="d-flex flex-nowrap">
        <div class="d-flex flex-column flex-shrink-0 p-3 bg-body-tertiary" style="width: 280px;">
            <div class="d-flex align-items-center mb-3 mb-md-0 me-md-auto text-decoration-none">
                <span class="fs-4">Admin<br>FinancieroAMS</span>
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
            <slot></slot>
        </section>
    </main>
</template>
