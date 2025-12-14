import { usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/shared/types/SharedPageProps';

export function useTenant() {
    const page = usePage<SharedPageProps>();

    return page.props.tenant;
}
