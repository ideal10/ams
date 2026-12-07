import { usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/shared/types/SharedPageProps';

export function useEntity() {
    const page = usePage<SharedPageProps>();

    return page.props.entity;
}
