import { http, router } from '@inertiajs/vue3';
import type { TenancySharedProps } from '@/types';

export const TENANT_SELECTION_HEADER = 'X-Tenant-Selection';

let selection: string | null = null;

function remember(tenancy: TenancySharedProps | undefined): void {
    if (tenancy !== undefined) {
        selection = tenancy.selection;
    }
}

function initialTenancy(): TenancySharedProps | undefined {
    if (typeof document === 'undefined') {
        return undefined;
    }

    const script = document.querySelector<HTMLScriptElement>(
        'script[data-page="app"]',
    );
    const rawPage =
        script?.textContent ?? document.getElementById('app')?.dataset.page;

    if (!rawPage) {
        return undefined;
    }

    try {
        const parsed = JSON.parse(rawPage) as {
            props?: { tenancy?: TenancySharedProps };
        };

        return parsed.props?.tenancy;
    } catch {
        return undefined;
    }
}

export function currentTenantSelection(): string | null {
    return selection;
}

export function initializeTenantSelection(): void {
    remember(initialTenancy());

    router.on('success', (event) => {
        remember(
            (event as CustomEvent).detail?.page?.props?.tenancy as
                | TenancySharedProps
                | undefined,
        );
    });

    http.onRequest((config) => {
        if (selection === null) {
            return config;
        }

        return {
            ...config,
            headers: {
                ...config.headers,
                [TENANT_SELECTION_HEADER]: selection,
            },
        };
    });
}
