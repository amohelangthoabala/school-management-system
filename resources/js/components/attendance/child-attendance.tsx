import { cn } from '@/lib/utils';

export type ChildAttendanceData = {
    present: number;
    absent: number;
    late: number;
    excused: number;
    days: { date: string; status: 'absent' | 'late' | 'excused' }[];
};

const words = { absent: 'Absent', late: 'Late', excused: 'Excused' } as const;

/** This term's register for a parent: days here, away, late. */
export default function ChildAttendance({
    attendance: a,
    firstName,
}: {
    attendance: ChildAttendanceData;
    firstName: string;
}) {
    const days = a.present + a.late + a.absent + a.excused;

    return (
        <section className="grid gap-4 rounded-3xl border border-border bg-card p-5 sm:p-8">
            <div>
                <h2 className="font-display text-2xl font-semibold">
                    Register, this term
                </h2>
                <p className="text-sm text-muted-foreground">
                    {firstName} was at school {a.present + a.late} of {days}{' '}
                    {days === 1 ? 'day' : 'days'}.
                </p>
            </div>
            <dl className="grid grid-cols-2 gap-2 text-center sm:grid-cols-4">
                {[
                    ['Here', a.present, 'text-primary'],
                    [
                        'Absent',
                        a.absent,
                        a.absent > 0 ? 'text-destructive' : '',
                    ],
                    ['Late', a.late, ''],
                    ['Excused', a.excused, ''],
                ].map(([label, n, tone]) => (
                    <div
                        key={label as string}
                        className="rounded-xl bg-muted/60 p-3"
                    >
                        <dd
                            className={cn(
                                'font-display text-2xl font-semibold tabular-nums',
                                tone as string,
                            )}
                        >
                            {n}
                        </dd>
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                    </div>
                ))}
            </dl>
            {a.days.length > 0 && (
                <ul className="grid gap-1 text-sm">
                    {a.days.map((d, i) => (
                        <li
                            key={i}
                            className="flex justify-between gap-3 border-b border-border py-1 last:border-0"
                        >
                            <span>{d.date}</span>
                            <span
                                className={cn(
                                    'font-medium',
                                    d.status === 'absent' && 'text-destructive',
                                )}
                            >
                                {words[d.status]}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
