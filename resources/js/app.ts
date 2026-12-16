import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeDensity } from '@/composables/useDensity';
import { initializeI18nFromDocument, listenForI18nUpdates } from '@/i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { formatDocumentTitle } from '@/lib/documentTitle';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeTenantSelection } from '@/lib/tenantSelection';

async function bootstrap(): Promise<void> {
    await initializeI18nFromDocument();
    listenForI18nUpdates();

    await createInertiaApp({
        title: (title) =>
            formatDocumentTitle(title, import.meta.env.VITE_APP_NAME),
        layout: (name) => {
            switch (true) {
                case name === 'Welcome':
                    return null;
                case name.startsWith('auth/'):
                    return AuthLayout;
                case name.startsWith('settings/'):
                    return [AppLayout, SettingsLayout];
                default:
                    return AppLayout;
            }
        },
        withApp: (app) => {
            app.directive('focus', {
                mounted: (el: HTMLElement, shouldFocus) => {
                    if (shouldFocus.value !== false) {
                        el.focus();
                    }
                },
            });
        },
        progress: {
            color: '#4F46E5',
        },
    });
}

void bootstrap();

initializeTheme();
initializeDensity();
initializeFlashToast();
initializeTenantSelection();
