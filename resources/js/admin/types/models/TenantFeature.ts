/** A tenant feature as the Admin screens get it (App\Enums\TenantFeature::options()). */
export type TenantFeatureOption = {
    value: string;
    label: string;
    /** In FEATURES_FORCE_OFF: off for every tenant, its switches locked. */
    forcedOff: boolean;
    /** Features it needs on (a warning when they are not). */
    requires: string[];
    /** Features it usually goes with (a softer warning). */
    recommends: string[];
};

/** One switch to save (TenantFeatureController@update). */
export type TenantFeatureChange = {
    tenant_id: string;
    feature: string;
    on: boolean;
};
