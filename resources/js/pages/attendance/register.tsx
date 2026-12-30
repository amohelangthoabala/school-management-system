import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, MessageSquare } from 'lucide-react';
import { useState } from 'react';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { index, save } from '@/routes/attendance';

type Status = 'present' | 'absent' | 'late' | 'excused';

type Props = {
    classroom: { id: number; name: string };
    date: string;
    today: string;
    taken: boolean;
    takenBy: string | null;
    learners: {
        id: number;
        name: string;
        photo_url: string | null;
        status: Status;
        remarks: string | null;
    }[];
};

const choices: { value: Status; label: string; on: string }[] = [
    {
        value: 'present',
        label: 'Here',
        on: 'border-primary bg-primary text-primary-foreground',
    },
    {
        value: 'absent',
        label: 'Absent',
        on: 'border-destructive bg-destructive text-white',
    },
    { value: 'late', label: 'Late', on: 'border-sun bg-sun text-foreground' },
    { value: 'excused', label: 'Excused', on: 'border-sky bg-sky text-white' },
];

/**
 * One class's register for one day. Everyone starts as here; tap whoever
 * isn't, then save.
 */
export default function Register({
    classroom,
    date,
    today,
    taken,
    takenBy,
    learners,
}: Props) {
    const getInitials = useInitials();
    const [notes, setNotes] = useState<number[]>(
        learners.filter((l) => l.remarks).map((l) => l.id),
    );
    const form = useForm({
        marks: learners.map((l) => ({
            student_id: l.id,
            status: l.status,
            remarks: l.remarks ?? '',
        })),
    });

    const set = (
        i: number,
        change: Partial<(typeof form.data.marks)[number]>,
    ) =>
        form.setData(
            'marks',
            form.data.marks.map((m, n) => (n === i ? { ...m, ...change } : m)),
        );

    const counts = form.data.marks.reduce<Record<Status, number>>(
        (c, m) => ({ ...c, [m.status]: c[m.status] + 1 }),
        { present: 0, absent: 0, late: 0, excused: 0 },
    );
    const day =
        date === today
            ? 'today'
            : new Date(`${date}T12:00:00`).toLocaleDateString('en-GB', {
                  weekday: 'long',
                  day: 'numeric',
                  month: 'long',
              });

    return (
        <>
            <Head title={`Register: ${classroom.name}`} />
            <PageBody>
                <div>
                    <Button variant="ghost" size="sm" asChild className="-ml-2">
                        <Link href={index({ query: { date } })}>
                            <ArrowLeft /> Register
                        </Link>
                    </Button>
                </div>
                <PageHeader
                    title={`${classroom.name}, ${day}`}
                    description={
                        taken
                            ? `Taken${takenBy ? ` by ${takenBy}` : ''}. Change anyone and save again.`
                            : 'Everyone starts as here. Tap whoever isn’t.'
                    }
                />

                {learners.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-border bg-card p-6 text-sm text-muted-foreground">
                        No learners in this class.
                    </p>
                ) : (
                    <form
                        className="grid max-w-3xl gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.submit(save([classroom.id, date]));
                        }}
                    >
                        <ul className="grid gap-2">
                            {learners.map((l, i) => {
                                const mark = form.data.marks[i];

                                return (
                                    <li
                                        key={l.id}
                                        className={cn(
                                            'grid gap-2 rounded-2xl border bg-card p-3',
                                            mark.status === 'absent'
                                                ? 'border-destructive/50'
                                                : 'border-border',
                                        )}
                                    >
                                        <div className="flex flex-wrap items-center gap-3">
                                            <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-sun-soft text-sm font-semibold">
                                                {l.photo_url ? (
                                                    <img
                                                        src={l.photo_url}
                                                        alt=""
                                                        className="size-full object-cover"
                                                    />
                                                ) : (
                                                    getInitials(l.name)
                                                )}
                                            </span>
                                            <span className="min-w-0 flex-1 font-medium">
                                                {l.name}
                                            </span>
                                            <div
                                                className="flex gap-1"
                                                role="radiogroup"
                                                aria-label={`${l.name}: here or not`}
                                            >
                                                {choices.map((c) => (
                                                    <button
                                                        key={c.value}
                                                        type="button"
                                                        role="radio"
                                                        aria-checked={
                                                            mark.status ===
                                                            c.value
                                                        }
                                                        onClick={() =>
                                                            set(i, {
                                                                status: c.value,
                                                            })
                                                        }
                                                        className={cn(
                                                            'rounded-lg border px-2.5 py-1.5 text-xs font-medium transition sm:text-sm',
                                                            mark.status ===
                                                                c.value
                                                                ? c.on
                                                                : 'border-border text-muted-foreground hover:bg-muted',
                                                        )}
                                                    >
                                                        {c.label}
                                                    </button>
                                                ))}
                                            </div>
                                            <button
                                                type="button"
                                                aria-label={`Add a note for ${l.name}`}
                                                onClick={() =>
                                                    setNotes((n) =>
                                                        n.includes(l.id)
                                                            ? n
                                                            : [...n, l.id],
                                                    )
                                                }
                                                className="text-muted-foreground hover:text-foreground"
                                            >
                                                <MessageSquare className="size-4" />
                                            </button>
                                        </div>
                                        {notes.includes(l.id) && (
                                            <Input
                                                value={mark.remarks}
                                                onChange={(e) =>
                                                    set(i, {
                                                        remarks: e.target.value,
                                                    })
                                                }
                                                placeholder="A note, e.g. “Sick, mother called”"
                                                maxLength={200}
                                            />
                                        )}
                                    </li>
                                );
                            })}
                        </ul>

                        <div className="sticky bottom-0 z-10 -mx-1 rounded-2xl border border-border bg-background/95 p-3 backdrop-blur">
                            <div className="flex items-center justify-between gap-3">
                                <p className="text-sm">
                                    <strong>
                                        {counts.present + counts.late}
                                    </strong>{' '}
                                    here
                                    {counts.absent > 0 && (
                                        <>
                                            {' '}
                                            ·{' '}
                                            <strong className="text-destructive">
                                                {counts.absent}
                                            </strong>{' '}
                                            absent
                                        </>
                                    )}
                                    {counts.late > 0 && (
                                        <> · {counts.late} late</>
                                    )}
                                    {counts.excused > 0 && (
                                        <> · {counts.excused} excused</>
                                    )}
                                </p>
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={form.processing}
                                >
                                    {form.processing && <Spinner />}
                                    {taken
                                        ? 'Save changes'
                                        : 'Save the register'}
                                </Button>
                            </div>
                        </div>
                    </form>
                )}
            </PageBody>
        </>
    );
}

Register.layout = {
    breadcrumbs: [{ title: 'Register', href: index() }],
};
