import { usePage } from '@inertiajs/vue3';
import type { OfficePageProps } from '@/office/types/OfficePageProps';

export function useIsEmbedded() {
    const page = usePage<OfficePageProps>();

    return page.props.isEmbedded;
}
