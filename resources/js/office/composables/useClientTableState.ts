import { computed, ref } from 'vue';

type SortValue = string | number | null | undefined;

export interface ClientTableOptions<Row> {
    /** Text a row is searched by. */
    searchText: (row: Row) => string;
    /** Value to order each sortable column by, keyed by the column id passed to `setSort`. */
    sortValues: Record<string, (row: Row) => SortValue>;
}

/**
 * Search and sort over rows that are already in the page (lists known to be
 * small and bounded), with the same `state` / `setSort` shape as
 * `useTableState`, which does the same through a server round trip.
 */
export function useClientTableState<Row>(rows: () => Row[], options: ClientTableOptions<Row>) {
    const state = ref<{ search?: string; sort?: string; direction?: 'asc' | 'desc' }>({});

    function setSort(column: string) {
        if (state.value.sort === column) {
            state.value.direction = state.value.direction === 'asc' ? 'desc' : 'asc';
        } else {
            state.value.sort = column;
            state.value.direction = 'asc';
        }
    }

    const visibleRows = computed(() => {
        const needle = state.value.search?.trim().toLowerCase();
        let result = needle
            ? rows().filter((row) => options.searchText(row).toLowerCase().includes(needle))
            : [...rows()];

        const valueOf = state.value.sort ? options.sortValues[state.value.sort] : undefined;

        if (valueOf) {
            const factor = state.value.direction === 'desc' ? -1 : 1;

            result = result.sort((a, b) => {
                const left = valueOf(a);
                const right = valueOf(b);

                if (left == null || right == null) {
                    return left == null ? (right == null ? 0 : 1) : -1;
                }

                return factor * (typeof left === 'number' && typeof right === 'number'
                    ? left - right
                    : String(left).localeCompare(String(right), undefined, { numeric: true }));
            });
        }

        return result;
    });

    return { state, setSort, visibleRows };
}
