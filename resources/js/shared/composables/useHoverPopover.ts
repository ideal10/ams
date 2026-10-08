import { ref } from 'vue';

export interface HoverInfo {
    title: string;
    lines: string[];
}

/**
 * State for a pointer-following info popover (the rate / cap explanations on
 * assessment details). Render it with `hoveredInfo` and `infoPopoverPos`, and
 * call `showInfo` / `hideInfo` from `mouseenter` / `mouseleave`.
 */
export function useHoverPopover() {
    const hoveredInfo = ref<HoverInfo | null>(null);
    const infoPopoverPos = ref({ x: 0, y: 0 });

    function showInfo(e: MouseEvent, title: string, lines: string[]) {
        hoveredInfo.value = { title, lines };
        infoPopoverPos.value = { x: e.clientX + 14, y: e.clientY - 8 };
    }

    function hideInfo() {
        hoveredInfo.value = null;
    }

    return { hoveredInfo, infoPopoverPos, showInfo, hideInfo };
}
