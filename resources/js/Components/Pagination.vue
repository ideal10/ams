<script setup>
import { computed } from 'vue'
import { Link, router } from '@inertiajs/vue3'

const props = defineProps({
    paginator: {
        type: Object,
        required: true
    },
    showPerPage: {
        type: Boolean,
        default: true
    },
    perPageOptions: {
        type: Array,
        default: () => [10, 25, 50, 100]
    }
})

const hasPages = computed(() => {
    return props.paginator?.last_page > 1
})

function formatLabel(label) {
    if (!label) return ''
    if (label.includes('Previous') || label.includes('pagination.previous')) {
        return '&laquo; Anterior'
    }
    if (label.includes('Next') || label.includes('pagination.next')) {
        return 'Siguiente &raquo;'
    }
    return label
}

function onPerPageChange(event) {
    const perPage = event.target.value
    const currentUrl = new URL(window.location.href)
    currentUrl.searchParams.set('per_page', perPage)
    currentUrl.searchParams.set('page', '1')

    router.get(
        currentUrl.pathname + currentUrl.search,
        {},
        {
            preserveState: true,
            preserveScroll: true
        }
    )
}
</script>

<template>
    <div v-if="paginator && (paginator.total > 0 || hasPages)" class="flex flex-col sm:flex-row items-center justify-between gap-4 pt-4 mt-2 border-t border-gray-200 dark:border-gray-700">
        <!-- Summary & Per-Page Controls -->
        <div class="flex flex-wrap items-center gap-4 text-sm text-gray-700 dark:text-gray-400">
            <div>
                Mostrando
                <span class="font-semibold text-gray-900 dark:text-white">{{ paginator.from ?? 0 }}</span>
                a
                <span class="font-semibold text-gray-900 dark:text-white">{{ paginator.to ?? 0 }}</span>
                de
                <span class="font-semibold text-gray-900 dark:text-white">{{ paginator.total ?? 0 }}</span>
                registros
            </div>

            <div v-if="showPerPage && paginator.total > 0" class="flex items-center space-x-1.5">
                <label for="per-page-select" class="text-xs text-gray-500 dark:text-gray-400">Mostrar:</label>
                <select
                    id="per-page-select"
                    :value="paginator.per_page"
                    @change="onPerPageChange"
                    class="bg-gray-50 border border-gray-300 text-gray-900 text-xs rounded-lg focus:ring-blue-500 focus:border-blue-500 py-1 px-2 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500 cursor-pointer"
                >
                    <option v-for="option in perPageOptions" :key="option" :value="option">
                        {{ option }}
                    </option>
                </select>
                <span class="text-xs text-gray-500 dark:text-gray-400">por pág.</span>
            </div>
        </div>

        <!-- Navigation Buttons -->
        <nav v-if="paginator.links && paginator.links.length > 3" aria-label="Paginación de tabla">
            <ul class="inline-flex -space-x-px text-sm h-8 rounded-lg shadow-sm">
                <li v-for="(link, index) in paginator.links" :key="index">
                    <!-- Disabled / No URL -->
                    <span
                        v-if="!link.url"
                        class="flex items-center justify-center px-3 h-8 leading-tight text-gray-400 bg-white border border-gray-300 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-600 cursor-not-allowed select-none"
                        :class="{
                            'rounded-s-lg': index === 0,
                            'rounded-e-lg': index === paginator.links.length - 1
                        }"
                        v-html="formatLabel(link.label)"
                    />
                    <!-- Active Page -->
                    <span
                        v-else-if="link.active"
                        aria-current="page"
                        class="flex items-center justify-center px-3 h-8 text-blue-600 border border-blue-300 bg-blue-50 hover:bg-blue-100 hover:text-blue-700 dark:border-gray-700 dark:bg-gray-700 dark:text-white font-semibold cursor-default"
                        :class="{
                            'rounded-s-lg': index === 0,
                            'rounded-e-lg': index === paginator.links.length - 1
                        }"
                        v-html="formatLabel(link.label)"
                    />
                    <!-- Active Link -->
                    <Link
                        v-else
                        :href="link.url"
                        preserve-scroll
                        preserve-state
                        class="flex items-center justify-center px-3 h-8 leading-tight text-gray-500 bg-white border border-gray-300 hover:bg-gray-100 hover:text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white transition-colors"
                        :class="{
                            'rounded-s-lg': index === 0,
                            'rounded-e-lg': index === paginator.links.length - 1
                        }"
                        v-html="formatLabel(link.label)"
                    />
                </li>
            </ul>
        </nav>
    </div>
</template>
