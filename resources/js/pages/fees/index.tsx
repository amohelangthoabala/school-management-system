import { Form, Head, Link } from '@inertiajs/react';
import {
    BellRing,
    ChevronDown,
    ChevronRight,
    Inbox,
    ReceiptText,
    Search,
    Settings2,
    Tent,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import EmptyState from '@/components/empty-state';
import Field from '@/components/field';
import FormDialog from '@/components/form-dialog';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/money';
import { cn } from '@/lib/utils';
import { bill, index, remind, setup, waiting } from '@/routes/fees';
import { index as chargesIndex } from '@/routes/fees/charges';
import { show as showStudent } from '@/routes/fees/students';

type Learner = {
    id: number;
    name: string;
    admission_number: string | null;
    classroom: string;
    owed: number;
    due_now: number;
    overdue: boolean;
};

type Props = {
    term: { id: number; name: string; start_date: string | null } | null;
    ready: boolean;
    totals: {
        billed: number;
        paid: number;
        outstanding: number;
        late: number;
        owing: number;
    };
    toBill: number;
    billedCount: number;
    dueDate: string;
    plan: string;
    waiting: number;
    classes: {
        id: number;
        name: string;
        learners: number;
        owing: Learner[];
        owed: number;
    }[];
    learners: Learner[];
};

/**
 * Fees for the office: bill the term, take a payment, see who owes.
 */
export default function Fees(props: Props) {
    const {
        term,
        ready,
        totals,
        toBill,
        billedCount,
        dueDate,
        plan,
        classes,
        learners,
    } = props;
    const [query, setQuery] = useState('');

    const matches = useMemo(() => {
        const q = query.trim().toLowerCase();

        if (q.length < 2) {
            return [];
        }

        return learners
            .filter(
                (l) =>
                    l.name.toLowerCase().includes(q) ||
                    (l.admission_number ?? '').toLowerCase().includes(q),
            )
            .slice(0, 8);
    }, [query, learners]);

    return (
        <>
            <Head title="Fees" />
            <PageBody>
                <PageHeader
                    title="Fees"
                    description="Bill the term, take payments, and see who still owes."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {props.waiting > 0 && (
                                <Button asChild>
                                    <Link href={waiting()}>
                                        <Inbox /> {props.waiting} to confirm
                                    </Link>
                                </Button>
                            )}
                            <Button variant="outline" asChild>
                                <Link href={chargesIndex()}>
                                    <Tent /> Other charges
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={setup()}>
                                    <Settings2 /> Fee amounts
                                </Link>
                            </Button>
                        </div>
                    }
                />

                {!ready ? (
                    <EmptyState
                        title="First, what does each grade pay?"
                        description="Set the fees per term once: tuition and anything else. Then Leseli bills every learner with one button."
                        action={
                            <Button asChild>
                                <Link href={setup()}>Set the fees</Link>
                            </Button>
                        }
                    />
                ) : (
                    <>
                        {/* Find a learner to take a payment */}
                        <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                            <h2 className="font-display text-lg font-semibold">
                                Take a payment
                            </h2>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder="Learner’s name or admission number"
                                    className="pl-9"
                                    autoFocus
                                />
                            </div>
                            {matches.length > 0 && (
                                <ul className="grid gap-1">
                                    {matches.map((l) => (
                                        <li key={l.id}>
                                            <Link
                                                href={showStudent(l.id)}
                                                className="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-muted"
                                            >
                                                <span className="min-w-0 flex-1">
                                                    <span className="block font-medium">
                                                        {l.name}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {l.classroom}
                                                        {l.admission_number
                                                            ? ` · ${l.admission_number}`
                                                            : ''}
                                                    </span>
                                                </span>
                                                <Owed learner={l} />
                                                <ChevronRight className="size-4 text-muted-foreground" />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {query.trim().length >= 2 &&
                                matches.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        No learner by that name or number.
                                    </p>
                                )}
                        </section>

                        {/* The term */}
                        <div className="grid gap-3 sm:grid-cols-3">
                            <Tile
                                label={`Billed${term ? `, ${term.name}` : ''}`}
                                value={money(totals.billed)}
                            />
                            <Tile
                                label={`Paid${term ? `, ${term.name}` : ''}`}
                                value={money(totals.paid)}
                            />
                            <Tile
                                label={`Still owed, ${totals.owing} ${totals.owing === 1 ? 'learner' : 'learners'}`}
                                value={money(totals.outstanding)}
                                note={
                                    totals.late > 0
                                        ? `${money(totals.late)} of it late`
                                        : undefined
                                }
                                strong
                            />
                        </div>

                        {term && toBill > 0 && (
                            <section className="flex flex-col gap-3 rounded-2xl border-2 border-primary/30 bg-card p-5 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="font-display text-lg font-semibold">
                                        {billedCount === 0
                                            ? `Bill ${term.name}`
                                            : `${toBill} ${toBill === 1 ? 'learner' : 'learners'} not billed for ${term.name} yet`}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        One bill per learner from their grade’s
                                        fees, extras and discount. Parents hear
                                        on WhatsApp and see it on Leseli.
                                    </p>
                                </div>
                                <FormDialog
                                    trigger={
                                        <Button size="lg" className="shrink-0">
                                            <ReceiptText /> Bill {toBill}{' '}
                                            {toBill === 1
                                                ? 'learner'
                                                : 'learners'}
                                        </Button>
                                    }
                                    title={`Bill ${term.name}`}
                                    description={`${toBill} ${toBill === 1 ? 'learner gets a bill' : 'learners get a bill'}. Money parents paid in advance goes on it.`}
                                    form={bill.form()}
                                    submitLabel="Send the bills"
                                >
                                    {(errors) => (
                                        <>
                                            <input
                                                type="hidden"
                                                name="term_id"
                                                value={term.id}
                                            />
                                            <Field
                                                label="Pay by"
                                                hint={plan}
                                                htmlFor="due_date"
                                                error={
                                                    errors.due_date ??
                                                    errors.term_id
                                                }
                                            >
                                                <Input
                                                    id="due_date"
                                                    name="due_date"
                                                    type="date"
                                                    defaultValue={dueDate}
                                                    required
                                                />
                                            </Field>
                                        </>
                                    )}
                                </FormDialog>
                            </section>
                        )}

                        {/* Who owes, class by class */}
                        <section className="grid gap-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="font-display text-2xl font-semibold">
                                    Who still owes
                                </h2>
                                {totals.owing > 0 && (
                                    <RemindButton label="Remind everyone who owes" />
                                )}
                            </div>
                            {classes.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    No learners in classes this year yet.
                                </p>
                            )}
                            <div className="grid gap-2">
                                {classes.map((c) => (
                                    <details
                                        key={c.id}
                                        className="group rounded-2xl border border-border bg-card"
                                    >
                                        <summary className="flex cursor-pointer list-none items-center gap-3 p-4">
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-semibold">
                                                    {c.name}
                                                </span>
                                                <span className="text-sm text-muted-foreground">
                                                    {c.owing.length > 0
                                                        ? `${c.owing.length} of ${c.learners} owe`
                                                        : billedCount === 0
                                                          ? `${c.learners} ${c.learners === 1 ? 'learner' : 'learners'}, not billed yet`
                                                          : c.learners === 1
                                                            ? 'Paid up'
                                                            : `All ${c.learners} paid up`}
                                                </span>
                                            </span>
                                            {c.owed > 0 && (
                                                <span className="font-semibold tabular-nums">
                                                    {money(c.owed)}
                                                </span>
                                            )}
                                            <ChevronDown className="size-4 text-muted-foreground transition group-open:rotate-180" />
                                        </summary>
                                        {c.owing.length > 0 && (
                                            <div className="grid gap-1 border-t border-border p-3">
                                                {c.owing.map((l) => (
                                                    <Link
                                                        key={l.id}
                                                        href={showStudent(l.id)}
                                                        className="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-muted"
                                                    >
                                                        <span className="min-w-0 flex-1 font-medium">
                                                            {l.name}
                                                        </span>
                                                        <Owed learner={l} />
                                                    </Link>
                                                ))}
                                                <div className="px-3 pt-2">
                                                    <RemindButton
                                                        classroomId={c.id}
                                                        label={`Remind ${c.name}`}
                                                        small
                                                    />
                                                </div>
                                            </div>
                                        )}
                                    </details>
                                ))}
                            </div>
                        </section>
                    </>
                )}
            </PageBody>
        </>
    );
}

function Tile({
    label,
    value,
    note,
    strong = false,
}: {
    label: string;
    value: string;
    note?: string;
    strong?: boolean;
}) {
    return (
        <div
            className={cn(
                'rounded-2xl border border-border bg-card p-4',
                strong && 'border-primary/40',
            )}
        >
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-1 font-display text-2xl font-semibold tabular-nums">
                {value}
            </p>
            {note && (
                <p className="text-sm font-medium text-destructive">{note}</p>
            )}
        </div>
    );
}

function Owed({ learner: l }: { learner: Learner }) {
    if (l.owed <= 0) {
        return (
            <span className="text-sm font-medium text-primary">Paid up</span>
        );
    }

    return (
        <span
            className={cn(
                'text-sm font-semibold tabular-nums',
                l.overdue && 'text-destructive',
            )}
        >
            {money(l.owed)}
            {l.due_now > 0 && l.due_now < l.owed && (
                <span className="block text-xs font-normal">
                    {money(l.due_now)} late
                </span>
            )}
        </span>
    );
}

function RemindButton({
    classroomId,
    label,
    small = false,
}: {
    classroomId?: number;
    label: string;
    small?: boolean;
}) {
    return (
        <Form
            {...remind.form()}
            options={{ preserveScroll: true }}
            onBefore={() =>
                window.confirm(
                    'Send a WhatsApp reminder to each family that still owes? Families reminded in the last three days are skipped.',
                )
            }
        >
            {({ processing }) => (
                <>
                    {classroomId && (
                        <input
                            type="hidden"
                            name="classroom_id"
                            value={classroomId}
                        />
                    )}
                    <Button
                        type="submit"
                        variant="outline"
                        size={small ? 'sm' : 'default'}
                        disabled={processing}
                    >
                        <BellRing /> {label}
                    </Button>
                </>
            )}
        </Form>
    );
}

Fees.layout = {
    breadcrumbs: [{ title: 'Fees', href: index() }],
};
