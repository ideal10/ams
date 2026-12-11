/**
 * Locks the page scroll while a drawer or side panel is open, without the
 * layout jumping sideways: the scrollbar disappears with `overflow: hidden`,
 * so the body gets a right padding of the same width until it is unlocked.
 *
 * (A permanent `scrollbar-gutter: stable` avoided the jump too, but left a
 * blank strip down the right edge on pages that don't scroll.)
 */
export function lockScroll(): void {
    const scrollbar = window.innerWidth - document.documentElement.clientWidth;

    document.body.style.paddingRight = scrollbar > 0 ? `${scrollbar}px` : '';
    document.body.classList.add('overflow-hidden');
}

export function unlockScroll(): void {
    document.body.classList.remove('overflow-hidden');
    document.body.style.paddingRight = '';
}
