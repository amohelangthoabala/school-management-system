import { Head, Link, router } from '@inertiajs/react';
import { UserPlus, X } from 'lucide-react';
import WhoPicker from '@/components/fees/who-picker';
import type { PickerClass, PickerLearner } from '@/components/fees/who-picker';
import FormDialog from '@/components/form-dialog';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { money } from '@/lib/money';
import { index as feesIndex } from '@/routes/fees';
import { add, index, remove, show } from '@/routes/fees/charges';
import { show as feesOf } from '@/routes/fees/students';

type Props = {
    charge: {
        id: number;
        title: string;
        description: string | null;
        amount: number;
        due_date: string | null;
        collected: number;
        owed: number;
    };
    bills: {
        id: number;
        student_id: number;
        name: string | null;
        classroom: string | null;
        paid: number;
        balance: number;
    }[];
    classes: PickerClass[];
    learners: PickerLearner[];
};

/** One charge: who has it, who has paid, and adding or taking off learners. */
export default function Charge({ charge, bills, classes, learners }: Props) {
    const paid = bills.filter((b) => b.balance <= 0).length;

    return (
        <>
            <Head title={charge.title} />
            <PageBody>
                <PageHeader
                    title={charge.title}
                    description={[
                        money(charge.amount),
                        charge.due_date ? `pay by ${charge.due_date}` : null,
                        charge.description,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    actions={
                        <FormDialog
                            trigger={
                                <Button variant="outline">
                                    <UserPlus /> Add learners
                                </Button>
                            }
                            title={`Add learners to ${charge.title}`}
                            description="They get a bill, and their parents hear on WhatsApp."
                            form={add.form(charge.id)}
                            submitLabel="Bill them"
                            wide
                        >
                            {(e) => (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <WhoPicker
                                        classes={classes}
                                        learners={learners}
                                        exclude={bills.map((b) => b.student_id)}
                                        error={e.classroom_ids ?? e.student_ids}
                                    />
                                </div>
                            )}
                        </FormDialog>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <Tile label="Paid" value={`${paid} of ${bills.length}`} />
                    <Tile label="Collected" value={money(charge.collected)} />
                    <Tile label="Still to come" value={money(charge.owed)} />
                </div>

                <ul className="grid gap-1 rounded-2xl border border-border bg-card p-2">
                    {bills.length === 0 && (
                        <li className="p-3 text-sm text-muted-foreground">
                            No one has this bill.
                        </li>
                    )}
                    {bills.map((b) => (
                        <li
                            key={b.id}
                            className="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-muted/50"
                        >
                            <Link
                                href={feesOf(b.student_id)}
                                className="min-w-0 flex-1"
                            >
                                <span className="block font-medium">
                                    {b.name}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {b.classroom}
                                </span>
                            </Link>
                            <span className="text-sm tabular-nums">
                                {b.balance <= 0 ? (
                                    <span className="font-medium text-primary">
                                        Paid
                                    </span>
                                ) : b.paid > 0 ? (
                                    `${money(b.balance)} left`
                                ) : (
                                    <span className="text-muted-foreground">
                                        Not paid
                                    </span>
                                )}
                            </span>
                            {b.paid === 0 && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Take ${b.name} off`}
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                `Take ${b.name} off ${charge.title}? Their bill is cancelled.`,
                                            )
                                        ) {
                                            router.delete(
                                                remove.url({
                                                    charge: charge.id,
                                                    invoice: b.id,
                                                }),
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                >
                                    <X />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            </PageBody>
        </>
    );
}

function Tile({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-2xl border border-border bg-card p-4">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-1 font-display text-2xl font-semibold tabular-nums">
                {value}
            </p>
        </div>
    );
}

Charge.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Fees', href: feesIndex() },
        { title: 'Other charges', href: index() },
        { title: props.charge.title, href: show(props.charge.id) },
    ],
});
