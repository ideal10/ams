import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { PrivateUser } from '@/private/types/models/PrivateUser';
import type { Navigation, NavigationIndexEntry } from '@/private/types/Navigation';

export interface PrivatePageProps extends SharedPageProps {
    isEmbedded: boolean,
    auth: {
        user: PrivateUser | null,
        /** Permission names the user holds. Hides controls only; the server enforces access. */
        permissions: string[],
    },
    navigation: Navigation,
    /** Every reachable link, for the shortcut search. */
    navigationIndex: NavigationIndexEntry[],
};
