import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { CounterUser } from '@/counter/types/models/CounterUser';

export interface CounterPageProps extends SharedPageProps {
    auth: {
        user: CounterUser | null
    }
};
