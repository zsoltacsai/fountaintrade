export type PermissionItem = {
    name: string;
    description: string;
    held: boolean;
};

export type PermissionGroup = {
    module: string;
    permissions: PermissionItem[];
};
