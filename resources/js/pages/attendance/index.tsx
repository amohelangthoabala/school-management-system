import { Head, Link, router } from '@inertiajs/react';
import { Check, ChevronLeft, ChevronRight, ClipboardList } from 'lucide-react';
import EmptyState from '@/components/empty-state';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/attendance';
import { show as showStudent } from '@/routes/students';

type Props = {
    date: string;
    today: string;
    isAdmin: boolean;
    classes: {
        id: number;
        name: string;
        learners: number;
        taken: boolean;
        present: number;
        absent: number;
        late: number;
        taken_by: string | null;
    }[];
    absentees: {
        id: number;
        name: string;
        classroom: string | null;
        remarks: string | null;
    }[];
    often: {
        id: number;
        name: string;
        classroom: string | null;
        absent: number;
    }[];
};

const shift = (date: string, days: number) => {
    const d = new Date(`${date}T12:00:00`);
    d.setDate(d.getDate() + days);

    return d.toISOString().slice(0, 10);
};

const label = (date: string, today: string) =>
    date === today
        ? 'Today'
        : new Date(`${date}T12:00:00`).toLocaleDateString('en-GB', {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
          });

/**
 * The day's registers: which classes are done, who is absent, and the
 * learners who are often away.
 */
export default function Attendance({
    date,
    today,
    isAdmin,
    classes,
    absentees,
    often,
}: Props) {
    const done = classes.filter((c) => c.taken).length;
    const go = (d: string) =>
        router.get(
            index.url({ query: { date: d } }),
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Register" />
            <PageBody>
                <PageHeader
                    title="Register"
                    description={
                        isAdmin
                            ? 'Every class’s morning register. Parents of absent learners hear on WhatsApp the same morning.'
                            : 'Take your class’s register each morning. It takes a minute: everyone starts as here; tap whoever isn’t.'
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="The day before"
                        onClick={() => go(shift(date, -1))}
                    >
                        <ChevronLeft />
                    </Button>
                    <p className="min-w-40 text-center font-display text-lg font-semibold">
                        {label(date, today)}
                    </p>
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="The day after"
                        disabled={date >= today}
                        onClick={() => go(shift(date, 1))}
                    >
                        <ChevronRight />
                    </Button>
                    <Input
                        type="date"
                        value={date}
                        max={today}
                        onChange={(e) => e.target.value && go(e.target.value)}
                        className="w-auto"
                        aria-label="Choose a day"
                    />
                    {classes.length > 0 && (
                        <p className="ml-auto text-sm text-muted-foreground">
                            {done} of {classes.length}{' '}
                            {classes.length === 1 ? 'register' : 'registers'}{' '}
                            taken
                        </p>
                    )}
                </div>

                {classes.length === 0 ? (
                    <EmptyState
                        title="No class to take"
                        description={
                            isAdmin
                                ? 'Add this year’s classes first.'
                                : 'You take the register for the class you are class teacher of. Ask the office to set you as one.'
                        }
                    />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {classes.map((c) => (
                            <Link
                                key={c.id}
                                href={show([c.id, date])}
                                className={cn(
                                    'flex items-center gap-3 rounded-2xl border bg-card p-4 transition hover:bg-muted',
                                    c.taken
                                        ? 'border-border'
                                        : 'border-primary/50',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-10 shrink-0 items-center justify-center rounded-xl',
                                        c.taken
                                            ? 'bg-primary/10 text-primary'
                                            : 'bg-sun-soft',
                                    )}
                                >
                                    {c.taken ? (
                                        <Check className="size-5" />
                                    ) : (
                                        <ClipboardList className="size-5" />
                                    )}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-semibold">
                                        {c.name}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {c.taken
                                            ? `${c.present} here · ${c.absent} absent${c.late ? ` · ${c.late} late` : ''}`
                                            : `${c.learners} ${c.learners === 1 ? 'learner' : 'learners'} · not taken yet`}
                                    </span>
                                    {c.taken && c.taken_by && (
                                        <span className="block text-xs text-muted-foreground">
                                            by {c.taken_by}
                                        </span>
                                    )}
                                </span>
                                {!c.taken && (
                                    <span className="text-sm font-medium text-primary">
                                        Take it
                                    </span>
                                )}
                            </Link>
                        ))}
                    </div>
                )}

                {isAdmin && absentees.length > 0 && (
                    <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                        <h2 className="font-display text-lg font-semibold">
                            Absent {date === today ? 'today' : 'that day'} (
                            {absentees.length})
                        </h2>
                        <ul className="grid gap-1 text-sm sm:grid-cols-2">
                            {absentees.map((a) => (
                                <li key={a.id}>
                                    <Link
                                        href={showStudent(a.id)}
                                        className="text-primary"
                                    >
                                        {a.name}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {' '}
                                        · {a.classroom}
                                        {a.remarks ? ` · ${a.remarks}` : ''}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {isAdmin && often.length > 0 && (
                    <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                        <div>
                            <h2 className="font-display text-lg font-semibold">
                                Often away
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Absent 3 days or more in the last 30. Worth a
                                call to the parents.
                            </p>
                        </div>
                        <ul className="grid gap-1 text-sm">
                            {often.map((o) => (
                                <li
                                    key={o.id}
                                    className="flex justify-between gap-3"
                                >
                                    <span>
                                        <Link
                                            href={showStudent(o.id)}
                                            className="text-primary"
                                        >
                                            {o.name}
                                        </Link>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {o.classroom}
                                        </span>
                                    </span>
                                    <span className="font-medium tabular-nums">
                                        {o.absent} days
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </PageBody>
        </>
    );
}

Attendance.layout = {
    breadcrumbs: [{ title: 'Register', href: index() }],
};
