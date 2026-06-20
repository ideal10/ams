import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

export interface TableState {
    page?: number;
    search?: string;
    sort?: string;
    direction?: 'asc' | 'desc';
    [key: string]: string | number | undefined;
}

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

    watch(state, (value) => {
        router.reload({ data: { ...value, page: undefined }, preserveScroll: true });
    }, { deep: true });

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
