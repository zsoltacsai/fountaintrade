export const DEFAULT_APP_NAME = 'Vendolum';

export function resolveAppName(configured?: string | null): string {
    const name = configured?.trim();

    return name ? name : DEFAULT_APP_NAME;
}

export function formatDocumentTitle(
    title: string,
    configuredAppName?: string | null,
): string {
    const appName = resolveAppName(configuredAppName);

    return title ? `${title} - ${appName}` : appName;
}
