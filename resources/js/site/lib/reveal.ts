/**
 * Reveal-on-scroll for the public site.
 *
 * Adds a `data-reveal` attribute to a curated set of elements (cards,
 * section headings, CTAs) and observes them with IntersectionObserver.
 * When an element enters the viewport, `is-visible` is toggled and CSS
 * handles the fade + slide transition (see resources/css/ideal10/components.css).
 *
 * Runs in the browser only, after each page is mounted (SiteLayout), so it
 * works the same on the server-rendered first page and on Inertia visits.
 * Skips anything under `[data-no-reveal]` and honors `prefers-reduced-motion`.
 * Returns a function that stops observing.
 */
const REVEAL_SELECTORS = [
    '.card',
    '.card-interactive',
    '.card-soft',
    '.kicker',
    '.heading-section',
    '.heading-page',
    '.lead',
    '.lead-lg',
    '.btn-primary',
    '.btn-secondary',
];

export function initReveal(root: ParentNode = document): () => void {
    if (typeof window === 'undefined') return () => {};

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return () => {};

    const viewportHeight = window.innerHeight || document.documentElement.clientHeight;

    for (const el of root.querySelectorAll(REVEAL_SELECTORS.join(','))) {
        if (el.hasAttribute('data-reveal')) continue;
        if (el.closest('[data-no-reveal]')) continue;

        // Skip elements that are already on screen: animating them would
        // cause a visible flash, since this runs after the first paint.
        const rect = el.getBoundingClientRect();
        if (rect.top < viewportHeight && rect.bottom > 0) continue;

        el.setAttribute('data-reveal', '');
    }

    for (const container of root.querySelectorAll('[data-reveal-stagger]')) {
        container.querySelectorAll('[data-reveal]').forEach((el, i) => {
            if (!el.hasAttribute('data-reveal-delay')) {
                el.setAttribute('data-reveal-delay', String(Math.min(i + 1, 5)));
            }
        });
    }

    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            }
        },
        // Start just before the element scrolls in, so by the time it is on
        // screen it is already mostly visible instead of a blank gap.
        { threshold: 0, rootMargin: '0px 0px 10% 0px' },
    );

    for (const el of root.querySelectorAll('[data-reveal]')) {
        observer.observe(el);
    }

    return () => observer.disconnect();
}
