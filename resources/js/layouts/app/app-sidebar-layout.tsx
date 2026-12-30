import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import SignInCard, { useSignInFlash } from '@/components/parents/sign-in-card';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const signIn = useSignInFlash();

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {signIn && (
                    <div className="px-4 pt-4 sm:px-6">
                        <SignInCard details={signIn} />
                    </div>
                )}
                {children}
            </AppContent>
        </AppShell>
    );
}
