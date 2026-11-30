import { dpa, home, privacy, terms } from '@/routes/localized';

export const publicPages = ['home', 'terms', 'privacy', 'dpa'] as const;

export type PublicPage = (typeof publicPages)[number];

export function isPublicPage(value: string | null): value is PublicPage {
    return value !== null && (publicPages as readonly string[]).includes(value);
}

export function publicPageUrl(
    page: string | null,
    locale: string,
): string | null {
    if (page === null || !isPublicPage(page)) {
        return null;
    }

    const routes = { home, terms, privacy, dpa };

    return routes[page].url({ locale });
}
