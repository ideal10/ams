import { computed, watch } from 'vue';
import { router } from '@inertiajs/vue3';

const keyOf = (years: number[]): string => [...years].sort((a, b) => a - b).join(',');

/**
 * Asks the server for the amounts of the ticked years each time they change:
 * a document rounds its years together, so the browser never adds them up.
 *
 * `previewedYears` are the years the current prop was computed for, or
 * undefined where there is nothing to preview. `isCurrent` is false until the
 * answer for the ticked years arrives; show no total meanwhile.
 */
export function useAmountsPreview(prop: string, selectedYears: () => number[], previewedYears: () => number[] | undefined) {
    const isCurrent = computed(() => keyOf(previewedYears() ?? []) === keyOf(selectedYears()));

    let cancelPrevious: (() => void) | undefined;

    watch(() => keyOf(selectedYears()), (years) => {
        cancelPrevious?.();
        cancelPrevious = undefined;

        if (previewedYears() === undefined || isCurrent.value) {
            return;
        }

        router.reload({
            only: [prop],
            data: { preview_years: years },
            preserveUrl: true,
            onCancelToken: (token) => {
                cancelPrevious = token.cancel;
            },
        });
    }, { immediate: true });

    return { isCurrent };
}
