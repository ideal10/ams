import { usePage } from '@inertiajs/vue3';
import type { PublicPageProps } from '@/public/types/PublicPageProps';

export function useCounterUser() {
    const page = usePage<PublicPageProps>();

    return page.props.auth.user;
}
