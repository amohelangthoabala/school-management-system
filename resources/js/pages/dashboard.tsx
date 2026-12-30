import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import {
    ChevronRight,
    Inbox,
    ArrowRight,
    Check,
    Copy,
    ExternalLink,
    Globe,
    HeartHandshake,
    Palette,
    School,
    ShieldEllipsis,
    UserRoundCog,
    UsersRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { Announcement } from '@/components/announcements/announcement-card';
import LatestAnnouncements from '@/components/announcements/latest-announcements';
import Chalkboard from '@/components/chalkboard';
import type { ChalkItem } from '@/components/chalkboard';
import {
    LittleLearnersArt,
    SeniorStudentsArt,
} from '@/components/illustrations';
import { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as applicationsIndex } from '@/routes/applications';
import { show as registerShow } from '@/routes/attendance';
import { show as showChild } from '@/routes/children';
import { update as updateSchoolPage } from '@/routes/school-page';
import { branding, journey } from '@/routes/setup';
import { update as updateBranding } from '@/routes/setup/branding';
import { skip as skipStep } from '@/routes/setup/journey';
import { useLogoColours } from '@/pages/setup/branding';
import { show as showStudent } from '@/routes/students';

type Props = {
    currentYear: string | null;
    currentTerm: string | null;
    isAdmin: boolean;
    stats?: {
        students: number;
        staff: number;
        classes: number;
        guardians: number;
    };
    setup?: { complete: boolean; steps: ChalkItem[] };
    verified?: boolean;
    suggestLook?: boolean;
    publicPage?: { url: string; published: boolean };
    pendingApplications?: number;
    unfinishedApplications?: number;
    myClasses?: {
        id: number;
        name: string;
        students_count: number;
        is_class_teacher: boolean;
        register_taken: boolean | null;
    }[];
    myChildren?: { id: number; full_name: string; classroom: string | null }[];
    announcements?: Announcement[];
};

function greeting(): string {
    const hour = new Date().getHours();

    if (hour < 12) {
        return 'Good morning';
    }

    return hour < 17 ? 'Good afternoon' : 'Good evening';
}

function StatCard({
    icon: Icon,
    label,
    value,
    tone,
}: {
    icon: LucideIcon;
    label: string;
    value: number;
    tone: string;
}) {
    return (
        <div className="rounded-2xl border border-border bg-card p-5">
            <span
                className={`inline-flex size-9 items-center justify-center rounded-xl ${tone}`}
            >
                <Icon className="size-5" />
            </span>
            <p className="mt-4 font-display text-3xl font-semibold tabular-nums">
                {value}
            </p>
            <p className="text-sm text-muted-foreground">{label}</p>
        </div>
    );
}

export default function Dashboard({
    currentYear,
    currentTerm,
    isAdmin,
    stats,
    setup,
    verified,
    suggestLook,
    publicPage,
    pendingApplications,
    unfinishedApplications,
    myClasses,
    myChildren,
    announcements,
}: Props) {
    const { auth, school } = usePage().props;
    // The office sees new applications arrive without a refresh.
    usePoll(
        20000,
        { only: ['pendingApplications', 'unfinishedApplications'] },
        { autoStart: isAdmin === true },
    );

    return (
        <>
            <Head title="Dashboard" />
            <PageBody>
                {/* Welcome */}
                <section className="relative overflow-hidden rounded-3xl border border-border bg-card">
                    <div className="pointer-events-none absolute inset-0 bg-ruled opacity-50" />
                    <div className="relative flex flex-col gap-6 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
                        <div>
                            <p className="text-sm font-medium text-muted-foreground">
                                {school?.name}
                            </p>
                            <h1 className="mt-1 font-display text-3xl font-semibold tracking-tight sm:text-4xl">
                                {greeting()}, {auth.user.name.split(' ')[0]}
                            </h1>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {currentYear
                                    ? `School year ${currentYear}${currentTerm ? ` · ${currentTerm}` : ''}`
                                    : 'No current school year set yet.'}
                            </p>
                        </div>
                        <div className="hidden gap-1 md:flex">
                            <LittleLearnersArt className="h-24 w-auto" />
                            <SeniorStudentsArt className="h-24 w-auto" />
                        </div>
                    </div>
                </section>

                {/* Admin: waiting for verification */}
                {isAdmin && suggestLook && (
                    <LookSuggestion
                        name={school?.name ?? ''}
                        logo={school?.logo_url ?? null}
                    />
                )}

                {isAdmin && verified === false && (
                    <section className="flex flex-col gap-3 rounded-2xl border border-sun/60 bg-sun-soft/60 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex gap-3">
                            <ShieldEllipsis className="mt-0.5 size-5 shrink-0 text-[color-mix(in_oklch,var(--sun)_60%,var(--ink))]" />
                            <div className="text-sm">
                                <p className="font-semibold">
                                    Your school is waiting for verification
                                </p>
                                <p className="text-muted-foreground">
                                    Set everything up in the meantime. Once our
                                    team has verified the school, you can
                                    message parents, publish your school page
                                    and accept payments.
                                </p>
                            </div>
                        </div>
                    </section>
                )}

                {/* Admin: applications waiting for a decision */}
                {isAdmin &&
                    ((pendingApplications ?? 0) > 0 ||
                        (unfinishedApplications ?? 0) > 0) && (
                        <Link
                            href={applicationsIndex(
                                (pendingApplications ?? 0) > 0
                                    ? undefined
                                    : { query: { status: 'draft' } },
                            )}
                            className="flex items-center gap-3 rounded-2xl border border-border bg-card px-5 py-4 transition hover:bg-muted/60"
                        >
                            <span className="flex size-10 items-center justify-center rounded-xl bg-sun-soft">
                                <Inbox className="size-5" />
                            </span>
                            <span className="min-w-0 flex-1 text-sm">
                                <span className="block font-semibold">
                                    {(pendingApplications ?? 0) > 0
                                        ? pendingApplications === 1
                                            ? '1 application waiting'
                                            : `${pendingApplications} applications waiting`
                                        : unfinishedApplications === 1
                                          ? '1 parent is filling in an application'
                                          : `${unfinishedApplications} parents are filling in applications`}
                                </span>
                                <span className="text-muted-foreground">
                                    {(pendingApplications ?? 0) > 0
                                        ? 'Parents applied from your school page. Accept or decline them.'
                                        : 'They started on your school page but haven’t sent it yet. You can remind them.'}
                                    {(pendingApplications ?? 0) > 0 &&
                                        (unfinishedApplications ?? 0) > 0 &&
                                        ` ${unfinishedApplications} more not finished yet.`}
                                </span>
                            </span>
                            <ChevronRight className="size-4 text-muted-foreground" />
                        </Link>
                    )}

                {/* Admin: the school's public page */}
                {isAdmin && publicPage && (
                    <SchoolPageCard
                        url={publicPage.url}
                        published={publicPage.published}
                        verified={verified === true}
                    />
                )}

                {/* Admin: the setup chalkboard until setup is finished */}
                {isAdmin && setup && !setup.complete && (
                    <section className="grid items-center gap-6 rounded-3xl border border-border bg-card p-6 sm:p-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
                        <div>
                            <h2 className="font-display text-2xl font-semibold">
                                Getting your school ready
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {setup.steps.filter((s) => s.done).length} of{' '}
                                {setup.steps.length} done. Pick up where you
                                left off; it only takes a few minutes per step.
                            </p>
                            <Button className="mt-5" asChild>
                                <Link href={journey()}>
                                    Continue setting up <ArrowRight />
                                </Link>
                            </Button>
                        </div>
                        <Chalkboard
                            title="Before the first bell"
                            items={setup.steps}
                        />
                    </section>
                )}

                {/* Admin: numbers */}
                {isAdmin && stats && (
                    <section className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <StatCard
                            icon={UsersRound}
                            label="Active students"
                            value={stats.students}
                            tone="bg-sky-soft text-sky"
                        />
                        <StatCard
                            icon={UserRoundCog}
                            label="Staff"
                            value={stats.staff}
                            tone="bg-leaf-soft text-leaf"
                        />
                        <StatCard
                            icon={School}
                            label="Classes this year"
                            value={stats.classes}
                            tone="bg-sun-soft text-[color-mix(in_oklch,var(--sun)_70%,var(--ink))]"
                        />
                        <StatCard
                            icon={HeartHandshake}
                            label="Guardians"
                            value={stats.guardians}
                            tone="bg-coral-soft text-coral"
                        />
                    </section>
                )}

                {/* Class teachers: today's register */}
                {myClasses
                    ?.filter((c) => c.register_taken === false)
                    .map((c) => (
                        <Link
                            key={`register-${c.id}`}
                            href={registerShow({ classroom: c.id })}
                            className="flex items-center gap-3 rounded-2xl border-2 border-primary/40 bg-card p-4 hover:bg-muted"
                        >
                            <span className="min-w-0 flex-1">
                                <span className="block font-display text-lg font-semibold">
                                    Take {c.name}’s register
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    Everyone starts as here; tap whoever isn’t.
                                    It takes a minute.
                                </span>
                            </span>
                            <ChevronRight className="size-5 text-muted-foreground" />
                        </Link>
                    ))}

                {/* Teachers: their classes */}
                {myClasses && myClasses.length > 0 && (
                    <section className="rounded-3xl border border-border bg-card p-6 sm:p-8">
                        <h2 className="font-display text-2xl font-semibold">
                            Your classes
                        </h2>
                        <ul className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {myClasses.map((c) => (
                                <li
                                    key={c.id}
                                    className="rounded-2xl border border-border bg-background p-4"
                                >
                                    <p className="font-semibold">{c.name}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {c.students_count === 1
                                            ? '1 learner'
                                            : `${c.students_count} learners`}
                                        {c.is_class_teacher
                                            ? ' · Class teacher'
                                            : ''}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {/* Parents: their children */}
                {myChildren && myChildren.length > 0 && (
                    <section className="rounded-3xl border border-border bg-card p-6 sm:p-8">
                        <h2 className="font-display text-2xl font-semibold">
                            Your children
                        </h2>
                        <ul className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {myChildren.map((child) => (
                                <li key={child.id}>
                                    {/* The whole card is the link: easy to tap on a phone. */}
                                    <Link
                                        href={
                                            isAdmin
                                                ? showStudent(child.id)
                                                : showChild(child.id)
                                        }
                                        className="flex items-center gap-3 rounded-2xl border border-border bg-sun-soft/40 p-4 transition-colors hover:bg-sun-soft active:bg-sun-soft"
                                    >
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold">
                                                {child.full_name}
                                            </span>
                                            <span className="block text-sm text-muted-foreground">
                                                {child.classroom ??
                                                    'Not in a class yet'}
                                            </span>
                                            {!isAdmin && (
                                                <span className="mt-2 block text-sm font-medium text-primary">
                                                    Marks and report cards
                                                </span>
                                            )}
                                        </span>
                                        <ChevronRight className="size-5 shrink-0 text-muted-foreground" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {announcements && (
                    <LatestAnnouncements announcements={announcements} />
                )}

                {!isAdmin && !myClasses?.length && !myChildren?.length && (
                    <section className="rounded-3xl border border-dashed border-border bg-card p-8 text-center text-muted-foreground">
                        Nothing here yet. Your school will add you to classes or
                        link you to your children soon.
                    </section>
                )}
            </PageBody>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};

function SchoolPageCard({
    url,
    published,
    verified,
}: {
    url: string;
    published: boolean;
    verified: boolean;
}) {
    const [copiedText, copy] = useClipboard();
    const display = url.replace(/^https?:\/\//, '');

    return (
        <section className="flex flex-col gap-4 rounded-2xl border border-border bg-card px-5 py-4 lg:flex-row lg:items-center">
            <div className="flex min-w-0 flex-1 gap-3">
                <span
                    className={cn(
                        'flex size-10 shrink-0 items-center justify-center rounded-xl',
                        published ? 'bg-leaf-soft' : 'bg-muted',
                    )}
                >
                    <Globe
                        className={cn(
                            'size-5',
                            published ? 'text-leaf' : 'text-muted-foreground',
                        )}
                    />
                </span>
                <div className="min-w-0 text-sm">
                    <p className="flex flex-wrap items-center gap-2 font-semibold">
                        Your school page
                        <span
                            className={cn(
                                'rounded-full px-2 py-0.5 text-xs font-medium',
                                published
                                    ? 'bg-leaf-soft text-foreground'
                                    : 'bg-muted text-muted-foreground',
                            )}
                        >
                            {published ? 'Live' : 'Not public yet'}
                        </span>
                    </p>
                    <a
                        href={url}
                        target="_blank"
                        rel="noreferrer"
                        className="block truncate font-mono text-[13px] text-primary underline-offset-4 hover:underline"
                    >
                        {display}
                    </a>
                    <p className="mt-0.5 text-muted-foreground">
                        {published
                            ? 'Share it with parents: it shows your school and where to sign in.'
                            : verified
                              ? 'Hidden for now. Parents can still sign in there.'
                              : 'Until your school is verified it shows only your name and the sign-in button.'}
                    </p>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => void copy(url)}
                >
                    {copiedText === url ? <Check /> : <Copy />}
                    {copiedText === url ? 'Copied' : 'Copy link'}
                </Button>
                <Button variant="outline" size="sm" asChild>
                    <a href={url} target="_blank" rel="noreferrer">
                        <ExternalLink /> Open
                    </a>
                </Button>
                {verified && (
                    <Button
                        size="sm"
                        variant={published ? 'ghost' : 'default'}
                        onClick={() =>
                            router.put(
                                updateSchoolPage.url(),
                                { published: !published },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {published ? 'Hide page' : 'Publish page'}
                    </Button>
                )}
            </div>
        </section>
    );
}

/**
 * A new school's first nudge: the colours in its logo, ready to use as
 * its look across Leseli, its school page and its printouts.
 */
function LookSuggestion({ name, logo }: { name: string; logo: string | null }) {
    const colours = useLogoColours(logo);
    const [brand, accent] = colours;
    const [saving, setSaving] = useState(false);

    return (
        <section className="relative overflow-hidden rounded-3xl border-2 border-primary/30 bg-card p-6 sm:p-8">
            <div className="flex flex-col gap-6 sm:flex-row sm:items-center">
                <div className="flex shrink-0 items-center gap-3">
                    {logo ? (
                        <img
                            src={logo}
                            alt=""
                            className="size-16 rounded-2xl bg-white object-contain p-1 shadow-sm"
                        />
                    ) : (
                        <span className="flex size-16 items-center justify-center rounded-2xl bg-sun-soft">
                            <Palette className="size-7" />
                        </span>
                    )}
                    {brand && (
                        <span className="flex -space-x-2">
                            {[brand, accent ?? brand].map((c, i) => (
                                <span
                                    key={i}
                                    className="size-10 rounded-full border-4 border-card shadow-sm"
                                    style={{ backgroundColor: c }}
                                />
                            ))}
                        </span>
                    )}
                </div>
                <div className="min-w-0 flex-1">
                    <h2 className="font-display text-2xl font-semibold">
                        Make Leseli look like {name}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {brand
                            ? 'We looked at your logo and picked out these colours. Use them as your school’s look? They show on your school page, the application form and every report you print.'
                            : 'Add your logo and colours. They show on your school page, the application form and every report you print.'}
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {brand ? (
                            <Button
                                disabled={saving}
                                onClick={() =>
                                    router.post(
                                        updateBranding.url(),
                                        {
                                            brand_color: brand,
                                            accent_color: accent ?? brand,
                                        },
                                        {
                                            preserveScroll: true,
                                            onStart: () => setSaving(true),
                                            onFinish: () => setSaving(false),
                                        },
                                    )
                                }
                            >
                                <Check /> Use these colours
                            </Button>
                        ) : null}
                        <Button variant={brand ? 'outline' : 'default'} asChild>
                            <Link href={branding()}>
                                <Palette />
                                {brand ? 'Choose my own' : 'Add your look'}
                            </Link>
                        </Button>
                        <Button
                            variant="ghost"
                            onClick={() =>
                                router.post(
                                    skipStep.url(),
                                    { step: 'school' },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Keep Leseli’s colours
                        </Button>
                    </div>
                </div>
            </div>
        </section>
    );
}
