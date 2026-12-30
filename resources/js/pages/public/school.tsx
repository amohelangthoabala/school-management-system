import { joiningAmount } from '@/components/fees/joining-fee';
import type { JoiningSummary } from '@/components/fees/joining-fee';
import { money } from '@/lib/money';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarClock,
    Info,
    Mail,
    MapPin,
    Phone,
    ShieldCheck,
} from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { EaselScene } from '@/components/illustrations';
import { Button } from '@/components/ui/button';
import { formatDay } from '@/lib/utils';
import type { ApplicationWindow } from '@/lib/utils';
import { dashboard, home } from '@/routes';
import { index as applicationsPage } from '@/routes/applications';
import { apply, login as schoolLogin } from '@/routes/schools';

type Props = {
    page: {
        name: string;
        slug: string;
        logo_url: string | null;
        is_public: boolean;
        levels: string[];
        about: string | null;
        phone: string | null;
        email: string | null;
        address: string | null;
        country: string | null;
        applications_open: boolean;
        window: ApplicationWindow | null;
        joining: JoiningSummary | null;
    };
    /** Why parents can't apply yet; only the school's admins get this. */
    ownerNote: keyof typeof OWNER_NOTES | null;
};

const OWNER_NOTES = {
    not_verified: {
        title: 'Parents can’t apply yet: your school isn’t verified',
        body: 'Until the Leseli team verifies your school, this page shows only your name and the sign-in button. Once it is verified, publish the page from your dashboard and the “Apply for your child” button appears here.',
        link: { label: 'Go to your dashboard', href: dashboard() },
    },
    not_published: {
        title: 'Parents can’t apply yet: your page isn’t published',
        body: 'Your school is verified. Publish your school page from your dashboard and the “Apply for your child” button appears here.',
        link: { label: 'Publish from your dashboard', href: dashboard() },
    },
    switched_off: {
        title: 'Online applications are switched off',
        body: 'Switch on “Take applications” on the Applications page to show the “Apply for your child” button here.',
        link: { label: 'Open Applications', href: applicationsPage() },
    },
    not_yet: {
        title: 'Applications haven’t opened yet',
        body: 'You set an opening date for applications. Parents see when they open; the “Apply for your child” button appears on that day.',
        link: { label: 'Change the dates', href: applicationsPage() },
    },
    closed: {
        title: 'Applications have closed',
        body: 'The closing date you set has passed. Parents who already started can still finish and send. To take more, change or clear the closing date.',
        link: { label: 'Change the dates', href: applicationsPage() },
    },
} as const;

export default function PublicSchool({ page, ownerNote }: Props) {
    const { auth, name } = usePage().props;
    const initials = page.name
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase();

    return (
        <>
            <Head title={page.name} />
            <div className="flex min-h-svh flex-col bg-background">
                <header className="border-t-4 border-b border-t-brand border-b-border bg-card">
                    <div className="mx-auto flex h-20 max-w-5xl items-center justify-between gap-4 px-4 sm:px-6">
                        <div className="flex min-w-0 items-center gap-3">
                            <span className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-border bg-white font-display text-lg font-semibold text-ink">
                                {page.logo_url ? (
                                    <img
                                        src={page.logo_url}
                                        alt={`${page.name} logo`}
                                        className="size-full object-contain"
                                    />
                                ) : (
                                    initials
                                )}
                            </span>
                            <div className="min-w-0">
                                <p className="truncate font-display text-xl font-semibold text-primary">
                                    {page.name}
                                </p>
                                {page.levels.length > 0 && (
                                    <p className="truncate text-sm text-muted-foreground">
                                        {page.levels.join(' · ')}
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            {page.applications_open && (
                                <Button
                                    asChild
                                    className="hidden bg-highlight text-highlight-foreground hover:bg-highlight/85 sm:inline-flex"
                                >
                                    <Link href={apply(page.slug)}>
                                        Apply for your child
                                    </Link>
                                </Button>
                            )}
                            <Button
                                asChild
                                variant={
                                    page.applications_open
                                        ? 'outline'
                                        : 'default'
                                }
                            >
                                {auth.user ? (
                                    <Link href={dashboard()}>
                                        Open your account
                                    </Link>
                                ) : (
                                    <Link href={schoolLogin(page.slug)}>
                                        Sign in
                                    </Link>
                                )}
                            </Button>
                        </div>
                    </div>
                </header>

                {ownerNote && (
                    <div className="mx-auto mt-6 w-full max-w-5xl px-4 sm:px-6">
                        <div className="flex gap-3 rounded-2xl border border-highlight bg-highlight/10 p-4 text-sm">
                            <Info className="mt-0.5 size-5 shrink-0 text-primary" />
                            <div>
                                <p className="font-medium">
                                    {OWNER_NOTES[ownerNote].title}
                                </p>
                                <p className="mt-1 text-muted-foreground">
                                    {OWNER_NOTES[ownerNote].body}
                                </p>
                                <Link
                                    href={OWNER_NOTES[ownerNote].link.href}
                                    className="mt-2 inline-flex items-center gap-1 font-medium text-primary underline-offset-4 hover:underline"
                                >
                                    {OWNER_NOTES[ownerNote].link.label}
                                    <ArrowRight className="size-4" />
                                </Link>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    Only your school’s admins see this note.
                                </p>
                            </div>
                        </div>
                    </div>
                )}

                <main className="mx-auto grid w-full max-w-5xl flex-1 items-center gap-10 px-4 py-12 sm:px-6 lg:grid-cols-2">
                    <div>
                        {page.is_public ? (
                            <>
                                <p className="inline-flex items-center gap-1.5 rounded-full bg-leaf-soft px-3 py-1 text-xs font-medium">
                                    <ShieldCheck className="size-3.5 text-leaf" />{' '}
                                    Verified school
                                </p>
                                <h1 className="mt-4 font-display text-4xl font-semibold tracking-tight">
                                    Welcome to {page.name}
                                </h1>
                                {page.about && (
                                    <p className="mt-4 whitespace-pre-line text-muted-foreground">
                                        {page.about}
                                    </p>
                                )}
                                <ul className="mt-6 space-y-2 text-sm">
                                    {page.address && (
                                        <li className="flex gap-2">
                                            <MapPin className="mt-0.5 size-4 text-muted-foreground" />
                                            {page.address}
                                            {page.country
                                                ? `, ${page.country}`
                                                : ''}
                                        </li>
                                    )}
                                    {page.phone && (
                                        <li className="flex gap-2">
                                            <Phone className="mt-0.5 size-4 text-muted-foreground" />
                                            <a
                                                href={`tel:${page.phone}`}
                                                className="hover:underline"
                                            >
                                                {page.phone}
                                            </a>
                                        </li>
                                    )}
                                    {page.email && (
                                        <li className="flex gap-2">
                                            <Mail className="mt-0.5 size-4 text-muted-foreground" />
                                            <a
                                                href={`mailto:${page.email}`}
                                                className="hover:underline"
                                            >
                                                {page.email}
                                            </a>
                                        </li>
                                    )}
                                </ul>
                            </>
                        ) : (
                            <>
                                <h1 className="font-display text-4xl font-semibold tracking-tight">
                                    {page.name}
                                </h1>
                                <p className="mt-4 text-muted-foreground">
                                    This school’s page isn’t public yet, so
                                    online applications aren’t open. To ask
                                    about a place, contact the school directly.
                                    Parents and staff can still sign in to see
                                    their own information.
                                </p>
                            </>
                        )}
                        {page.window && !page.applications_open && (
                            <ClosedNotice
                                window={page.window}
                                phone={page.phone}
                            />
                        )}
                        <div className="mt-8 flex flex-wrap gap-3">
                            {page.applications_open && (
                                <Button
                                    size="lg"
                                    asChild
                                    className="bg-highlight text-highlight-foreground shadow-sm hover:bg-highlight/85"
                                >
                                    <Link href={apply(page.slug)}>
                                        Apply for your child
                                        <ArrowRight />
                                    </Link>
                                </Button>
                            )}
                            <Button
                                size="lg"
                                variant={
                                    page.applications_open
                                        ? 'outline'
                                        : 'default'
                                }
                                asChild
                            >
                                {auth.user ? (
                                    <Link href={dashboard()}>
                                        Open your account
                                    </Link>
                                ) : (
                                    <Link href={schoolLogin(page.slug)}>
                                        Parent &amp; staff sign in
                                    </Link>
                                )}
                            </Button>
                        </div>
                        <ul className="mt-4 space-y-1.5 text-sm text-muted-foreground">
                            {page.applications_open && (
                                <li>
                                    <span className="font-medium text-foreground">
                                        New to the school?
                                    </span>{' '}
                                    Apply online and the school will reply on
                                    WhatsApp.
                                    {page.window?.close_on && (
                                        <>
                                            {' '}
                                            Applications close on{' '}
                                            <span className="font-medium text-foreground">
                                                {formatDay(
                                                    page.window.close_on,
                                                )}
                                            </span>
                                            .
                                        </>
                                    )}
                                </li>
                            )}
                            {page.applications_open && page.joining && (
                                <li>
                                    <span className="font-medium text-foreground">
                                        {page.joining.names.length === 1
                                            ? page.joining.names[0]
                                            : 'Joining fees'}
                                        :
                                    </span>{' '}
                                    {joiningAmount(page.joining)}, paid once
                                    your child is admitted.
                                    {page.joining.total === null && (
                                        <span className="block text-xs">
                                            {page.joining.by_grade
                                                .map(
                                                    (g) =>
                                                        `${g.grade} ${money(g.amount)}`,
                                                )
                                                .join(' · ')}
                                        </span>
                                    )}
                                </li>
                            )}
                            {!auth.user && (
                                <li>
                                    <span className="font-medium text-foreground">
                                        Parents and staff:
                                    </span>{' '}
                                    sign in with your phone number, email or
                                    username.
                                </li>
                            )}
                        </ul>
                    </div>
                    <EaselScene
                        items={['Register', 'Homework', 'Reports']}
                        done={2}
                        className="mx-auto w-full max-w-sm"
                    />
                </main>

                <footer className="border-t border-border">
                    <Link
                        href={home()}
                        className="mx-auto flex max-w-5xl items-center gap-2 px-4 py-5 text-sm text-muted-foreground sm:px-6"
                    >
                        <AppLogoIcon className="size-4 fill-current text-primary" />{' '}
                        Runs on {name}
                    </Link>
                </footer>
            </div>
        </>
    );
}

/** Why visitors can't apply right now, once the page is public. */
function ClosedNotice({
    window: w,
    phone,
}: {
    window: ApplicationWindow;
    phone: string | null;
}) {
    return (
        <div className="mt-6 flex gap-3 rounded-2xl border border-border bg-card p-4 text-sm">
            <CalendarClock className="mt-0.5 size-5 shrink-0 text-primary" />
            <div>
                <p className="font-medium">
                    {w.state === 'not_yet' && w.open_on
                        ? `Applications open on ${formatDay(w.open_on)}`
                        : 'Applications are closed for now'}
                </p>
                {w.closed_note && (
                    <p className="mt-1 whitespace-pre-line">{w.closed_note}</p>
                )}
                <p className="mt-1 text-muted-foreground">
                    {phone
                        ? `To ask about a place, call the school on ${phone}.`
                        : 'To ask about a place, contact the school.'}
                </p>
            </div>
        </div>
    );
}
