import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { CounterUser } from '@/public/types/models/CounterUser';

export interface PublicPageProps extends SharedPageProps {
    auth: {
        user: CounterUser | null
    }
};
