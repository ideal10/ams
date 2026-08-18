import { router } from '@inertiajs/vue3';

/**
 * financiero embeds Private pages in an iframe with `?embedded=1` on the
 * first load only; Inertia visits otherwise wouldn't carry it forward.
 */
export function installEmbeddedQueryPersistence(): void {
    const isEmbedded = new URLSearchParams(window.location.search).has('embedded');

    if (!isEmbedded) {
        return;
    }

    router.on('before', (event) => {
        if (!event.detail.visit.url.searchParams.has('embedded')) {
            event.detail.visit.url.searchParams.set('embedded', '1');
        }
    });
}
