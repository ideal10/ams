import { usePage } from '@inertiajs/vue3';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';

export function useIsEmbedded() {
    const page = usePage<PrivatePageProps>();

    return page.props.isEmbedded;
}
