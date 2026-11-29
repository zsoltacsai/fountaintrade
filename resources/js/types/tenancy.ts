export type TenantOption = {
    id: number;
    name: string;
    current: boolean;
};

export type TenancySharedProps = {
    current: { id: number; name: string } | null;
    selection: string | null;
    tenants: TenantOption[];
};
