import { usePage } from '@inertiajs/vue3';
import type { CounterPageProps } from '@/counter/types/CounterPageProps';

export function useCounterUser() {
    const page = usePage<CounterPageProps>();

    return page.props.auth.user;
}
