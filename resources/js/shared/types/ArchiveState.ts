/**
 * Resources managed with soft-delete semantics (transactional/operational records).
 * `is_trashed` is a computed boolean provided by the TrashedAttribute backend trait.
 */
export type ArchiveState = {
    is_trashed: boolean;
    deleted_at: string | null;
};
