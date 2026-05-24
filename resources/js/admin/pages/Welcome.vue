<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useAppName } from '@/shared/composables/useAppName';
import FlashMessages from '@/shared/components/FlashMessages.vue';
import Copyright from '@/shared/components/Copyright.vue';
import type { TenantPage } from '@/admin/types/TenantPage';

const appName = useAppName();

const { pages } = defineProps<{ pages: TenantPage[] }>();

function chunkArray<T>(array: T[], size: number): T[][] {
    const chunkedArray = [];
    for (let i = 0; i < array.length; i += size) {
        // slice() extracts elements from index i up to (but not including) i + size
        const chunk = array.slice(i, i + size);
        chunkedArray.push(chunk);
    }
    return chunkedArray;
}

const pagesColumns = chunkArray(pages, 4);
</script>

<style scoped>
.admin-link:hover {
    text-decoration: underline;
    color: rgb(var(--bs-danger-rgb)) !important;
}
</style>

<template>
    <Head :title="appName"></Head>

    <main class="w-100 h-100 overflow-y-auto">
        <FlashMessages></FlashMessages>

        <div class="px-4 py-5 my-5 text-center">
            <!-- <img class="d-block mx-auto mb-4" src="https://getbootstrap.com/docs/5.3/assets/brand/bootstrap-logo.svg" alt="" width="72" height="57"> -->
            <i class="d-block mx-auto mb-4 text-primary bi bi-book" style="font-size: 4.5rem;"></i>

            <h1 class="fw-semibold text-body-emphasis">{{ appName }}</h1>

            <div class="d-flex flex-column flex-md-row p-4 gap-4 py-md-5 text-start align-items-start justify-content-center">
                <div v-for="pages in pagesColumns" class="list-group">
                    <template v-for="page in pages">
                        <a :href="page.href" class="list-group-item list-group-item-action d-flex gap-3 py-3">
                            <!-- <img src="https://github.com/twbs.png" alt="" width="32" height="32" class="rounded-circle flex-shrink-0"> -->
                            <i class="text-primary bi bi-bookmark" style="font-size: 1.5rem;"></i>

                            <div class="d-flex gap-2 w-100 justify-content-between">
                                <div>
                                    <h6 class="mb-0">{{ page.name }}</h6>

                                    <p class="mb-0 opacity-75">{{ page.department }}</p>
                                </div>
                            </div>
                        </a>
                    </template>
                </div>
            </div>

            <div class="col-lg-6 mx-auto">
                <p class="lead mb-4">
                    Quickly design and customize responsive mobile-first sites with
                    Bootstrap, the world’s most popular front-end open source
                    toolkit, featuring Sass variables and mixins, responsive grid
                    system, extensive prebuilt components, and powerful JavaScript
                    plugins.
                </p>

                <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
                    <button type="button" class="btn btn-primary btn-lg px-4 gap-3">Primary button</button>

                    <button type="button" class="btn btn-outline-secondary btn-lg px-4">Secondary</button>
                </div>
            </div>

            <div class="container px-4 py-5 text-start">
                <h2 class="pb-2 border-bottom">Columns with icons</h2>
                <div class="row g-4 py-5 row-cols-1 row-cols-lg-3">
                    <div class="feature col">
                        <div class="feature-icon d-inline-flex align-items-center justify-content-center text-bg-primary bg-gradient fs-2 mb-3">
                            <svg class="bi" width="1em" height="1em" aria-hidden="true"><use xlink:href="#collection"></use></svg>
                        </div>
                        <h3 class="fs-2 text-body-emphasis">Featured title</h3>
                        <p>Paragraph of text beneath the heading to explain the heading. We'll add onto it with another sentence and probably just keep going until we run out of words.</p>
                        <a href="#" class="icon-link">
                            Call to action
                            <svg class="bi" aria-hidden="true"><use xlink:href="#chevron-right"></use></svg>
                        </a>
                    </div>
                    <div class="feature col">
                        <div class="feature-icon d-inline-flex align-items-center justify-content-center text-bg-primary bg-gradient fs-2 mb-3">
                            <svg class="bi" width="1em" height="1em" aria-hidden="true"><use xlink:href="#people-circle"></use></svg>
                        </div>
                        <h3 class="fs-2 text-body-emphasis">Featured title</h3>
                        <p>Paragraph of text beneath the heading to explain the heading. We'll add onto it with another sentence and probably just keep going until we run out of words.</p>
                        <a href="#" class="icon-link">
                            Call to action
                            <svg class="bi" aria-hidden="true"><use xlink:href="#chevron-right"></use></svg>
                        </a>
                    </div>
                    <div class="feature col">
                        <div class="feature-icon d-inline-flex align-items-center justify-content-center text-bg-primary bg-gradient fs-2 mb-3">
                            <svg class="bi" width="1em" height="1em" aria-hidden="true"><use xlink:href="#toggles2"></use></svg>
                        </div>
                        <h3 class="fs-2 text-body-emphasis">Featured title</h3>
                        <p>Paragraph of text beneath the heading to explain the heading. We'll add onto it with another sentence and probably just keep going until we run out of words.</p>
                        <a href="#" class="icon-link">
                            Call to action
                            <svg class="bi" aria-hidden="true"><use xlink:href="#chevron-right"></use></svg>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->

        <div class="container">
            <footer class="d-flex flex-wrap justify-content-between align-items-center py-3 my-4 border-top">
                <p class="col-md-4 mb-0 text-body-secondary"><Copyright></Copyright></p>

                <!-- Logo
                <a href="/" class="col-md-4 d-flex align-items-center justify-content-center mb-3 mb-md-0 me-md-auto link-body-emphasis text-decoration-none" aria-label="Bootstrap">
                    <svg class="bi me-2" width="40" height="32" aria-hidden="true"><use xlink:href="#bootstrap"></use></svg>
                </a>
                -->

                <ul class="nav col-md-4 justify-content-end">
                    <li class="nav-item">
                        <Link :href="route('admin.dashboard')" class="px-2 nav-link text-body-secondary admin-link">Administrador</Link>
                    </li>
                </ul>
            </footer>
        </div>
    </main>
</template>
