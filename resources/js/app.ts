import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeI18nFromDocument, listenForI18nUpdates } from '@/i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeTenantSelection } from '@/lib/tenantSelection';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

async function bootstrap(): Promise<void> {
    await initializeI18nFromDocument();
    listenForI18nUpdates();

    await createInertiaApp({
        title: (title) => (title ? `${title} - ${appName}` : appName),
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
            color: '#4B5563',
        },
    });
}

void bootstrap();

initializeTheme();
initializeFlashToast();
initializeTenantSelection();
