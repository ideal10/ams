import { usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/shared/types/SharedPageProps';

export function useFlashMessages() {
    const page = usePage<SharedPageProps>();

    return page.props.flash;
}
