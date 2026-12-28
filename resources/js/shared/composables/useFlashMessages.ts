import { usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/shared/types/SharedPageProps';

/**
 * The flash messages of the current page. Every read goes to the page props,
 * so a layout that stays mounted across visits to the same page (a POST that
 * redirects back to its own list) shows the new messages, not the ones it
 * was set up with.
 */
export function useFlashMessages(): SharedPageProps['flash'] {
    const page = usePage<SharedPageProps>();

    return new Proxy({} as SharedPageProps['flash'], {
        get: (_target, key) => page.props.flash?.[key as keyof SharedPageProps['flash']],
        has: (_target, key) => key in (page.props.flash ?? {}),
    });
}
