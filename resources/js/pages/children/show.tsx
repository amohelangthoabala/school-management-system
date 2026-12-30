import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText, GraduationCap, UserRound } from 'lucide-react';
import type { Announcement } from '@/components/announcements/announcement-card';
import LatestAnnouncements from '@/components/announcements/latest-announcements';
import ChildAttendance from '@/components/attendance/child-attendance';
import type { ChildAttendanceData } from '@/components/attendance/child-attendance';
import ChildFees from '@/components/fees/child-fees';
import type { ChildFeesData } from '@/components/fees/child-fees';
import { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { dashboard } from '@/routes';
import { report } from '@/routes/children';

type Child = {
    id: number;
    full_name: string;
    first_name: string;
    admission_number: string;
    photo_url: string | null;
    grade: string | null;
    classroom: string | null;
    class_teacher: string | null;
};

type Mark = {
    id: number;
    test: string;
    is_exam: boolean;
    subject: string | null;
    date: string | null;
    score: number;
    out_of: number;
    percentage: number | null;
    symbol: string | null;
};

type IssuedReport = {
    term_id: number;
    term: string | null;
    year: string | null;
    average: number | null;
    symbol: string | null;
    issued: string;
};

type Props = {
    child: Child;
    term: string | null;
    marks: Mark[];
    reports: IssuedReport[];
    announcements: Announcement[];
    fees: ChildFeesData | null;
    attendance: ChildAttendanceData | null;
};

const number = (n: number) => String(Number(n.toFixed(1)));

export default function ChildShow({
    child,
    term,
    marks,
    reports,
    announcements,
    fees,
    attendance,
}: Props) {
    const getInitials = useInitials();

    return (
        <>
            <Head title={child.full_name} />
            <PageBody>
                <div>
                    <Button variant="ghost" size="sm" asChild className="-ml-2">
                        <Link href={dashboard()}>
                            <ArrowLeft /> Dashboard
                        </Link>
                    </Button>
                </div>

                {/* Who and where */}
                <section className="flex items-center gap-4 rounded-3xl border border-border bg-card p-5 sm:gap-5 sm:p-8">
                    <span className="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-sun-soft font-display text-2xl font-semibold sm:size-20">
                        {child.photo_url ? (
                            <img
                                src={child.photo_url}
                                alt={child.full_name}
                                className="size-full object-cover"
                            />
                        ) : (
                            getInitials(child.full_name)
                        )}
                    </span>
                    <div className="min-w-0 flex-1">
                        <h1 className="font-display text-2xl font-semibold tracking-tight sm:text-3xl">
                            {child.full_name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Admission number {child.admission_number}
                        </p>
                        <div className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                            <span className="flex items-center gap-2">
                                <GraduationCap className="size-4 text-muted-foreground" />
                                {child.classroom
                                    ? child.grade &&
                                      child.grade !== child.classroom
                                        ? `${child.grade}, ${child.classroom}`
                                        : child.classroom
                                    : 'Not in a class yet'}
                            </span>
                            {child.class_teacher && (
                                <span className="flex items-center gap-2">
                                    <UserRound className="size-4 text-muted-foreground" />
                                    Class teacher: {child.class_teacher}
                                </span>
                            )}
                        </div>
                    </div>
                </section>

                {fees && (
                    <ChildFees
                        fees={fees}
                        childId={child.id}
                        childName={child.full_name}
                    />
                )}

                <LatestAnnouncements announcements={announcements} />

                {attendance && (
                    <ChildAttendance
                        attendance={attendance}
                        firstName={child.first_name}
                    />
                )}

                <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                    {/* Marks */}
                    <section className="rounded-3xl border border-border bg-card p-5 sm:p-8">
                        <h2 className="font-display text-2xl font-semibold">
                            Marks{term ? `, ${term}` : ''}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Tests and exams as teachers mark them.
                        </p>
                        {marks.length === 0 ? (
                            <p className="mt-5 rounded-2xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
                                No marks yet this term. They show here as soon
                                as {child.first_name}’s teachers enter them.
                            </p>
                        ) : (
                            <ul className="mt-5 divide-y divide-border">
                                {marks.map((m) => (
                                    <li
                                        key={m.id}
                                        className="flex items-center gap-4 py-3"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">
                                                {m.subject}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {m.test}
                                                {m.date ? ` · ${m.date}` : ''}
                                            </p>
                                        </div>
                                        <p className="text-right tabular-nums">
                                            <span className="font-semibold">
                                                {number(m.score)}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {' '}
                                                / {number(m.out_of)}
                                            </span>
                                        </p>
                                        <span className="flex w-14 flex-col items-center rounded-lg bg-muted px-2 py-1">
                                            <span className="font-semibold">
                                                {m.symbol ?? '–'}
                                            </span>
                                            {m.percentage !== null && (
                                                <span className="text-xs text-muted-foreground">
                                                    {Math.round(m.percentage)}%
                                                </span>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {/* Report cards */}
                    {/* On a phone, report cards come first. */}
                    <section className="order-first h-fit rounded-3xl border border-border bg-card p-6 lg:order-none">
                        <h2 className="font-display text-2xl font-semibold">
                            Report cards
                        </h2>
                        {reports.length === 0 ? (
                            <p className="mt-3 text-sm text-muted-foreground">
                                The school hasn’t issued a report card yet. It
                                shows here at the end of the term.
                            </p>
                        ) : (
                            <ul className="mt-4 grid gap-2">
                                {reports.map((r) => (
                                    <li key={r.term_id}>
                                        <Link
                                            href={report([child.id, r.term_id])}
                                            className="flex items-center gap-3 rounded-2xl border border-border p-3 hover:bg-accent"
                                        >
                                            <FileText className="size-5 shrink-0 text-muted-foreground" />
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-medium">
                                                    {r.term}
                                                    {r.year
                                                        ? `, ${r.year}`
                                                        : ''}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    Issued {r.issued}
                                                </span>
                                            </span>
                                            {r.average !== null && (
                                                <span className="text-right text-sm tabular-nums">
                                                    <span className="block font-semibold">
                                                        {r.symbol ?? ''}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {number(r.average)}%
                                                    </span>
                                                </span>
                                            )}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </PageBody>
        </>
    );
}

ChildShow.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
