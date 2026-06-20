/**
 * Resources managed with an is_active boolean (config/settings resources).
 * These are never soft-deleted — they are activated or deactivated.
 */
export type ActiveState = {
    is_active: boolean;
};
