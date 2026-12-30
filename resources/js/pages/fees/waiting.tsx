import { Form, Head, Link } from '@inertiajs/react';
import { Check, FileText } from 'lucide-react';
import EmptyState from '@/components/empty-state';
import Field from '@/components/field';
import FormDialog from '@/components/form-dialog';
import type { FeePayment } from '@/components/fees/fee-account';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/money';
import { index, waiting } from '@/routes/fees';
import { confirm, reject } from '@/routes/fees/payments';
import { show as showStudent } from '@/routes/fees/students';

type Waiting = FeePayment & {
    student: {
        id: number;
        name: string | null;
        admission_number: string | null;
    };
    payer_phone: string | null;
    owed: number;
};

/**
 * Payments parents sent with a photo of the slip or message: check each
 * against the bank statement or the school's phone, then confirm.
 */
export default function WaitingPayments({ payments }: { payments: Waiting[] }) {
    return (
        <>
            <Head title="Payments to confirm" />
            <PageBody>
                <PageHeader
                    title="Payments to confirm"
                    description="Parents paid and sent a photo of the slip or message. Check it on the bank statement or the school’s phone, then confirm: they get the receipt on WhatsApp."
                />
                {payments.length === 0 ? (
                    <EmptyState
                        title="Nothing to confirm"
                        description="When a parent sends a payment, it shows here."
                    />
                ) : (
                    <div className="grid max-w-4xl gap-4">
                        {payments.map((p) => (
                            <article
                                key={p.id}
                                className="grid gap-4 rounded-2xl border border-border bg-card p-5 sm:grid-cols-[10rem_1fr]"
                            >
                                <a
                                    href={p.proof_url ?? '#'}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="block overflow-hidden rounded-xl border border-border bg-muted"
                                >
                                    {p.proof_is_image && p.proof_url ? (
                                        <img
                                            src={p.proof_url}
                                            alt="Payment slip"
                                            className="h-40 w-full object-cover"
                                            loading="lazy"
                                        />
                                    ) : (
                                        <span className="flex h-40 flex-col items-center justify-center gap-2 text-sm text-primary">
                                            <FileText className="size-8" /> Open
                                            the PDF
                                        </span>
                                    )}
                                </a>
                                <div className="grid gap-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="font-display text-2xl font-semibold tabular-nums">
                                                {money(p.amount)}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {p.how}
                                                {p.reference
                                                    ? ` · ref ${p.reference}`
                                                    : ''}{' '}
                                                · paid {p.paid_on}
                                            </p>
                                        </div>
                                        <Link
                                            href={showStudent(p.student.id)}
                                            className="text-right text-sm"
                                        >
                                            <span className="block font-medium text-primary">
                                                {p.student.name}
                                            </span>
                                            <span className="text-muted-foreground">
                                                Family owes {money(p.owed)}
                                            </span>
                                        </Link>
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        Sent by {p.payer}
                                        {p.payer_phone
                                            ? ` (${p.payer_phone})`
                                            : ''}
                                    </p>
                                    <div className="flex flex-wrap items-end gap-2">
                                        <Form
                                            {...confirm.form(p.id)}
                                            options={{ preserveScroll: true }}
                                            className="flex flex-wrap items-end gap-2"
                                        >
                                            {({ processing, errors }) => (
                                                <>
                                                    <Field
                                                        label="Amount received (M)"
                                                        htmlFor={`amount-${p.id}`}
                                                        error={errors.amount}
                                                        className="w-44"
                                                    >
                                                        <Input
                                                            id={`amount-${p.id}`}
                                                            name="amount"
                                                            type="number"
                                                            min={1}
                                                            step="0.01"
                                                            defaultValue={
                                                                p.amount
                                                            }
                                                            required
                                                        />
                                                    </Field>
                                                    <Button
                                                        type="submit"
                                                        disabled={processing}
                                                    >
                                                        <Check /> Confirm
                                                    </Button>
                                                </>
                                            )}
                                        </Form>
                                        <FormDialog
                                            trigger={
                                                <Button variant="ghost">
                                                    Turn down
                                                </Button>
                                            }
                                            title="Turn down this payment"
                                            description="The parent sees your reason on Leseli and on WhatsApp."
                                            form={reject.form(p.id)}
                                            submitLabel="Turn it down"
                                        >
                                            {(errors) => (
                                                <Field
                                                    label="Why"
                                                    htmlFor={`note-${p.id}`}
                                                    error={errors.note}
                                                >
                                                    <Input
                                                        id={`note-${p.id}`}
                                                        name="note"
                                                        required
                                                        placeholder="e.g. Not on the bank statement; the photo is unclear"
                                                    />
                                                </Field>
                                            )}
                                        </FormDialog>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </PageBody>
        </>
    );
}

WaitingPayments.layout = {
    breadcrumbs: [
        { title: 'Fees', href: index() },
        { title: 'To confirm', href: waiting() },
    ],
};
