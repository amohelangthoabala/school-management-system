import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import EmptyState from '@/components/empty-state';
import Field from '@/components/field';
import WhoPicker from '@/components/fees/who-picker';
import type { PickerClass, PickerLearner } from '@/components/fees/who-picker';
import FormDialog from '@/components/form-dialog';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/money';
import { index as feesIndex } from '@/routes/fees';
import { index, show, store } from '@/routes/fees/charges';

type Charge = {
    id: number;
    title: string;
    amount: number;
    due_date: string | null;
    learners: number;
    paid: number;
    collected: number;
    owed: number;
};

/**
 * One-off charges: camps, holiday classes, trips. Each is billed to the
 * classes or learners chosen.
 */
export default function Charges({
    charges,
    classes,
    learners,
}: {
    charges: Charge[];
    classes: PickerClass[];
    learners: PickerLearner[];
}) {
    const newCharge = (
        <FormDialog
            trigger={
                <Button>
                    <Plus /> New charge
                </Button>
            }
            title="New charge"
            description="Each learner chosen gets a bill, and their parents hear on WhatsApp."
            form={store.form()}
            submitLabel="Send the bills"
            wide
        >
            {(e) => (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="What is it for?"
                        htmlFor="title"
                        error={e.title}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="title"
                            name="title"
                            required
                            placeholder="e.g. Grade 7 winter classes, Camp at Semonkong"
                        />
                    </Field>
                    <Field label="Amount (M)" htmlFor="amount" error={e.amount}>
                        <Input
                            id="amount"
                            name="amount"
                            type="number"
                            min={1}
                            step="0.01"
                            inputMode="decimal"
                            required
                        />
                    </Field>
                    <Field
                        label="Pay by"
                        htmlFor="due_date"
                        optional
                        error={e.due_date}
                    >
                        <Input id="due_date" name="due_date" type="date" />
                    </Field>
                    <Field
                        label="Note for parents"
                        htmlFor="description"
                        optional
                        error={e.description}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="description"
                            name="description"
                            placeholder="e.g. 4 to 15 July, 8am to 1pm, lunch included"
                        />
                    </Field>
                    <WhoPicker
                        classes={classes}
                        learners={learners}
                        error={e.who ?? e.classroom_ids ?? e.student_ids}
                    />
                </div>
            )}
        </FormDialog>
    );

    return (
        <>
            <Head title="Other charges" />
            <PageBody>
                <PageHeader
                    title="Other charges"
                    description="Camps, holiday classes, trips: anything only some learners pay, once."
                    actions={newCharge}
                />

                {charges.length === 0 ? (
                    <EmptyState
                        title="No charges yet"
                        description="Choose the classes or learners, the amount and the pay-by date. Each gets a bill they pay like school fees."
                        action={newCharge}
                    />
                ) : (
                    <ul className="grid gap-2">
                        {charges.map((c) => (
                            <li key={c.id}>
                                <Link
                                    href={show(c.id)}
                                    className="flex items-center gap-4 rounded-2xl border border-border bg-card p-4 hover:bg-muted/40"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">
                                            {c.title}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {money(c.amount)} · {c.learners}{' '}
                                            {c.learners === 1
                                                ? 'learner'
                                                : 'learners'}
                                            {c.due_date
                                                ? ` · pay by ${c.due_date}`
                                                : ''}
                                        </span>
                                    </span>
                                    <span className="text-right text-sm">
                                        <span className="block font-semibold tabular-nums">
                                            {c.paid} of {c.learners} paid
                                        </span>
                                        <span className="text-muted-foreground tabular-nums">
                                            {money(c.collected)} in
                                            {c.owed > 0
                                                ? `, ${money(c.owed)} to come`
                                                : ''}
                                        </span>
                                    </span>
                                    <ChevronRight className="size-4 text-muted-foreground" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
        </>
    );
}

Charges.layout = {
    breadcrumbs: [
        { title: 'Fees', href: feesIndex() },
        { title: 'Other charges', href: index() },
    ],
};
