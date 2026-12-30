import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import { applySchoolTheme } from '@/lib/school-theme';
import type { SchoolTheme } from '@/lib/school-theme';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Leseli';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('onboarding/'):
            case name.startsWith('public/'):
            case name.startsWith('invite/'):
            case name === 'setup/journey':
            case name.startsWith('cards/'):
            case name === 'reports/print':
            case name === 'fees/receipt':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#E9B949',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// ...and each school's own colours as people move between pages, or
// right after saving new ones (a form that returns to the same page).
router.on('navigate', (event) => {
    applySchoolTheme(event.detail.page.props.theme as SchoolTheme | undefined);
});
router.on('success', (event) => {
    applySchoolTheme(event.detail.page.props.theme as SchoolTheme | undefined);
});
