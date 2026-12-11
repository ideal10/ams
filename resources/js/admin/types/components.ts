// Prop shapes of the shared Admin components (resources/js/admin/components).

/** An entity's or entity link's logo, or its initials when it has none. */
export interface EntityLogoModel {
    name: string;
    url: string | null;
    initials: string;
}

/** When a data policy version was in force (PrivacyPolicyVersion::lifetime()). */
export interface PolicyLifetimeData {
    number: number;
    isCurrent: boolean;
    publishedAt: string;
    publishedBy?: string | null;
    publishedIp?: string | null;
    confirmedEmail?: string | null;
    replacedAt?: string | null;
    replacedBy?: number | null;
    withdrawnAt?: string | null;
    withdrawnBy?: string | null;
    withdrawalReason?: string | null;
    withdrawalConfirmedEmail?: string | null;
}

/** A code already sent to confirm a data policy action (ConfirmWithCode). */
export interface PendingCode {
    email: string;
    expiresAt: string;
    /** Seconds until another code may be sent. */
    resendIn: number;
}

/** A row of the dashboard's directory search. */
export interface DirectorySearchRow {
    key: string;
    /** Normalized name, entity and host, for matching. */
    text: string;
    href: string;
    logo: EntityLogoModel;
    name: string;
    /** The entity a sub-entity belongs to; null for an entity without sub-entities (opens its edit page). */
    entity: string | null;
    host: string | null;
}

export interface DirectorySearchData {
    rows: DirectorySearchRow[];
    entities: { id: number | string; name: string; logo: EntityLogoModel }[];
}

/** The dashboard's site visits card (App\Site\Support\VisitStats, prepared by the dashboard). */
export interface SiteVisitsData {
    has: boolean;
    days: number;
    tiles: { label: string; value: string | number; delta: { up: boolean; pct: number } | null }[];
    top: number;
    half: number;
    bars: { label: string; date: string; detail: string; height: number | null; views: number; visitors: number }[];
    axis: { first: string; middle: string };
    lists: { title: string; rows: { label: string; count: string | number; suffix?: string; width: number }[] }[];
}

/** What the reset password modal needs about a user. */
export interface ResetPasswordTarget {
    id: number;
    name: string;
    email: string | null;
}

/** The icon already chosen in an icon field (ServiceController::iconPicker()). */
export interface IconSelection {
    key: string | null;
    svg: string;
    label: string;
}
