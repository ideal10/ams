import { onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

export interface TableState {
    page?: number;
    search?: string;
    sort?: string;
    direction?: 'asc' | 'desc';
    [key: string]: string | number | undefined;
}

/** Wait for a pause in typing before reloading; sort and filter changes reload at once. */
export const SEARCH_DEBOUNCE_MS = 300;

export function useTableState(initialFilters: Record<string, string | number | undefined> = {}) {
    const params = new URLSearchParams(window.location.search);

    const state = ref<TableState>({
        search: params.get('search') ?? undefined,
        sort: params.get('sort') ?? undefined,
        direction: (params.get('direction') as 'asc' | 'desc') ?? undefined,
        ...Object.fromEntries(
            Object.entries(initialFilters).map(([key, fallback]) => [
                key, params.get(key) ?? fallback,
            ])
        ),
    });

    let reloadedSearch = state.value.search;
    let searchTimer: ReturnType<typeof setTimeout> | undefined;

    function reload() {
        clearTimeout(searchTimer);
        reloadedSearch = state.value.search;
        router.reload({ data: { ...state.value, page: undefined }, preserveScroll: true });
    }

    watch(state, (value) => {
        if (value.search !== reloadedSearch) {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(reload, SEARCH_DEBOUNCE_MS);

            return;
        }

        reload();
    }, { deep: true });

    onBeforeUnmount(() => clearTimeout(searchTimer));

    function setSort(column: string) {
        if (state.value.sort === column) {
            state.value.direction = state.value.direction === 'asc' ? 'desc' : 'asc';
        } else {
            state.value.sort = column;
            state.value.direction = 'asc';
        }
    }

    return { state, setSort };
}
