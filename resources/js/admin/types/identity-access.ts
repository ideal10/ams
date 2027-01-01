// What IdentityAccessController sends to the identity-access pages.

export type RequestStatus = 'open' | 'approved' | 'refused' | 'closed' | 'expired';

export interface AccessRequestRow {
    id: number;
    entity: string;
    name: string;
    email: string;
    status: RequestStatus;
    createdAt: string | null;
    expiresAt: string | null;
}

export interface AccountRow {
    id: string;
    name: string;
    email: string;
    number: string | null;
    active: boolean;
    support: boolean;
    createdAt: string | null;
    /** "Entidad (USUARIO)" of each link. */
    entities: string[];
}

/** Labels of each status; they double as translation keys. */
export const STATUS_LABELS: Record<RequestStatus, string> = {
    open: 'Por decidir',
    approved: 'Aprobada',
    refused: 'Rechazada',
    closed: 'Verificó por su cuenta',
    expired: 'Vencida',
};
