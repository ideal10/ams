import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { OfficeUser } from '@/private/types/models/OfficeUser';
import type { Navigation, NavigationIndexEntry } from '@/private/types/Navigation';

export interface PrivatePageProps extends SharedPageProps {
    isEmbedded: boolean,
    auth: {
        user: OfficeUser | null,
        /** Permission names the user holds. Hides controls only; the server enforces access. */
        permissions: string[],
    },
    navigation: Navigation,
    /** Every reachable link, for the shortcut search. */
    navigationIndex: NavigationIndexEntry[],
};
