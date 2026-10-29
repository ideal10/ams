import { nextTick, onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';

/** Below this width every item goes into a single "Menú" dropdown. */
const NARROW_QUERY = '(max-width: 767.98px)';

/**
 * Priority+ navigation: how many top-level items fit in the bar, the rest
 * going into a trailing "Más" dropdown.
 *
 * `measurer` is an invisible copy of the bar that renders every item plus the
 * "Más" toggle as its last child, so widths are known even for items that are
 * currently hidden. The bar is measured again whenever it resizes or the
 * items change.
 */
export function useNavOverflow(container: Ref<HTMLElement | null>, measurer: Ref<HTMLElement | null>, items: Ref<readonly unknown[]>) {
    const visibleCount = ref(items.value.length);
    const isNarrow = ref(false);

    let observer: ResizeObserver | null = null;
    let media: MediaQueryList | null = null;

    function measure(): void {
        const bar = container.value;
        const row = measurer.value;

        if (!bar || !row) {
            return;
        }

        isNarrow.value = media?.matches ?? false;

        if (isNarrow.value) {
            visibleCount.value = 0;

            return;
        }

        const elements = Array.from(row.children) as HTMLElement[];
        const itemWidths = elements.slice(0, items.value.length).map(element => element.getBoundingClientRect().width);
        const moreWidth = elements[items.value.length]?.getBoundingClientRect().width ?? 0;
        const gap = parseFloat(getComputedStyle(row).columnGap) || 0;
        const available = bar.clientWidth;

        const allWidth = itemWidths.reduce((sum, width) => sum + width, 0) + gap * Math.max(itemWidths.length - 1, 0);

        if (allWidth <= available) {
            visibleCount.value = itemWidths.length;

            return;
        }

        let used = moreWidth;
        let count = 0;

        for (const width of itemWidths) {
            if (used + gap + width > available) {
                break;
            }

            used += gap + width;
            count++;
        }

        visibleCount.value = count;
    }

    const remeasure = () => nextTick(measure);

    onMounted(() => {
        media = window.matchMedia(NARROW_QUERY);
        media.addEventListener('change', remeasure);

        if (typeof ResizeObserver !== 'undefined' && container.value) {
            observer = new ResizeObserver(() => measure());
            observer.observe(container.value);
        }

        // Fonts can change item widths after the first paint.
        document.fonts?.ready.then(remeasure);
        remeasure();
    });

    onBeforeUnmount(() => {
        observer?.disconnect();
        media?.removeEventListener('change', remeasure);
    });

    watch(items, remeasure);

    return { visibleCount, isNarrow, remeasure };
}
