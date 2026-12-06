export type EntityFormOptions = {
    parents: { id: string; name: string }[];
    levels: { id: number; name: string }[];
    tenants: { id: string; name: string }[];
    availableModules: { value: string; label: string }[];
};
