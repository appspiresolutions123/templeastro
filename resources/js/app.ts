
import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { loadLocale } from '@/composables/useTrans';
import { reveal } from '@/directives/reveal';
import AccountLayout from '@/layouts/AccountLayout.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import PartnerLayout from '@/layouts/PartnerLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Temple Astro';

router.on('before', (event) => {
    if (typeof window === 'undefined') return;

    const visit = event.detail.visit;

    const target =
        new URL(visit.url, window.location.origin).pathname.match(
            /^\/(te)(\/|$)/,
        )?.[1] ??
        (visit.data as Record<string, unknown> | undefined)?.locale;

    if (typeof target === 'string') {
        void loadLocale(target);
    }
});

router.on('success', (event) => {
    const locale = event.detail.page.props.locale;

    if (typeof locale === 'string') {
        void loadLocale(locale);
    }
});

const initialLocale =
    typeof document !== 'undefined'
        ? document.documentElement.lang || 'en'
        : 'en';

void loadLocale(initialLocale).then(() =>
    createInertiaApp({
        title: (title) => (title ? `${title} · ${appName}` : appName),

        layout: (name) => {
            switch (true) {
                case name.startsWith('sandbox/'):
                    return null;
                case name.startsWith('account/'):
                    return [PublicLayout, AccountLayout];
                case name.startsWith('admin/'):
                    return AdminLayout;
                case name.startsWith('partner/'):
                    return PartnerLayout;
                case name.startsWith('auth/'):
                    return AuthLayout;
                case name.startsWith('settings/'):
                    return [AdminLayout, SettingsLayout];
                default:
                    return PublicLayout;
            }
        },

        withApp: (app) => {
            app.directive('reveal', reveal);

            app.directive('focus', {
                mounted: (el: HTMLElement, shouldFocus) => {
                    if (shouldFocus.value !== false) {
                        el.focus();
                    }
                },
            });
        },

        progress: {
            color: '#FFC53D',
        },
    }),
);

// Browser-only initialization
if (typeof window !== 'undefined') {
    initializeTheme();
    initializeFlashToast();
}
