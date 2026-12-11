import type { SharedPageProps } from '@/shared/types/SharedPageProps';

/** The signed-in Admin user, as HandleInertiaRequests shares it. */
export interface AdminAuthUser {
    id: number;
    name: string;
    username: string;
    email: string | null;
    locale: string;
    /** Signed in with a temporary password: the panel asks for a new one first. */
    mustChangePassword: boolean;
    isSuperAdmin: boolean;
}

/** A sidebar link (App\AdminNavigation, resolved for this user). */
export interface AdminNavItem {
    label: string;
    /** An AdminIcon name. */
    icon: string;
    href: string;
    active: boolean;
    /** A count next to the label (unread messages), or null. */
    badge: number | null;
    /** Outside the Admin's Inertia bundle (Pulse): a plain link, full page load. */
    external: boolean;
}

export interface AdminNavGroup {
    label: string;
    items: AdminNavItem[];
}

export interface AdminNav {
    home: { href: string; active: boolean };
    groups: AdminNavGroup[];
}

/** Credentials shown once after creating a user or generating a temporary password. */
export interface TemporaryPasswordFlash {
    name: string;
    username: string;
    password: string;
    email?: string | null;
    /** true: also mailed; false: the mail failed; absent: not mailed. */
    emailed?: boolean | null;
}

/** Props shared with every Admin page (App\Http\Middleware\HandleInertiaRequests). */
export interface AdminPageProps extends SharedPageProps {
    flash: SharedPageProps['flash'] & { status?: string | null };
    auth: {
        user: AdminAuthUser | null;
        /** Permission names ("services.view"), or ['*'] for the Super admin. */
        can: string[];
    };
    /** The panel's language ("es", "en"). */
    locale: string;
    /** lang/{locale}.json, for __(). */
    translations: Record<string, string>;
    /** The sidebar; null on the guest pages. */
    adminNav: AdminNav | null;
    temporaryPassword: TemporaryPasswordFlash | null;
    /** The command runner is enabled and this user may use it (EnsureCommandRunnerIsAvailable). */
    commandRunnerAvailable: boolean;
}
