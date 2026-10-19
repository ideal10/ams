export interface PermissionOption {
    name: string,
    label: string,
}

export interface PermissionResourceGroup {
    resource: string,
    label: string,
    permissions: PermissionOption[],
}

export interface PermissionModuleGroup {
    module: string,
    label: string,
    resources: PermissionResourceGroup[],
}

export interface RoleSummary {
    id: number,
    name: string,
    label: string,
    is_built_in: boolean,
    is_protected: boolean,
    users_count: number,
    permissions_count: number,
}

export interface RoleDetail extends RoleSummary {
    permissions: string[],
}

export interface RoleOption {
    name: string,
    label: string,
}

export interface StaffUserRow {
    id: string,
    name: string,
    username: string,
    email: string | null,
    roles: string[],
}
