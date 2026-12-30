import { Link } from '@inertiajs/react';
import { ChevronDown, Receipt } from 'lucide-react';
import type { ReactNode } from 'react';
import { money } from '@/lib/money';
import { cn } from '@/lib/utils';

export type FeeInvoice = {
    id: number;
    number: string;
    student_id: number;
    child: string | null;
    term: string;
    due_date: string | null;
    overdue: boolean;
    total: number;
    paid: number;
    balance: number;
    status: string;
    due_now: number;
    parts: {
        due_date: string | null;
        amount: number;
        paid: number;
        late: boolean;
    }[];
    items: { description: string; amount: number }[];
};

export type FeePayment = {
    id: number;
    receipt_number: string | null;
    amount: number;
    status: 'pending' | 'successful' | 'failed' | 'refunded';
    how: string;
    reference: string | null;
    paid_on: string | null;
    note: string | null;
    payer: string | null;
    child?: string | null;
    proof_url: string | null;
    proof_is_image: boolean;
    receipt_url: string | null;
};

export type FeeAccountData = {
    owed: number;
    due_now: number;
    next: { due_date: string | null; amount: number } | null;
    credit: number;
    children: { id: number; name: string; owed: number }[];
    invoices: FeeInvoice[];
    payments: FeePayment[];
};

const paymentState: Record<
    FeePayment['status'],
    { label: string; tone: string }
> = {
    pending: {
        label: 'Waiting for the school',
        tone: 'bg-sun-soft text-foreground',
    },
    successful: { label: 'Received', tone: 'bg-primary/10 text-primary' },
    failed: {
        label: 'Not confirmed',
        tone: 'bg-destructive/10 text-destructive',
    },
    refunded: { label: 'Cancelled', tone: 'bg-muted text-muted-foreground' },
};

/** The family's bills, newest first, each opening to its lines. */
export function InvoiceList({
    invoices,
    showChild,
}: {
    invoices: FeeInvoice[];
    showChild: boolean;
}) {
    if (invoices.length === 0) {
        return <p className="text-sm text-muted-foreground">No bills yet.</p>;
    }

    return (
        <ul className="grid gap-2">
            {invoices.map((i) => (
                <li key={i.id}>
                    <details className="group rounded-xl border border-border">
                        <summary className="flex cursor-pointer list-none items-center gap-3 p-3">
                            <span className="min-w-0 flex-1">
                                <span className="block font-medium">
                                    {i.term || 'Fees'}
                                    {showChild && i.child
                                        ? ` · ${i.child}`
                                        : ''}
                                </span>
                                <span
                                    className={cn(
                                        'block text-xs',
                                        i.overdue
                                            ? 'font-medium text-destructive'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {i.balance <= 0
                                        ? `Paid · ${money(i.total)}`
                                        : i.due_now > 0
                                          ? `${money(i.due_now)} late, ${money(i.balance)} to pay of ${money(i.total)}`
                                          : `${money(i.balance)} to pay of ${money(i.total)}${i.parts.length > 0 ? `, in ${i.parts.length} parts` : i.due_date ? `, due ${i.due_date}` : ''}`}
                                </span>
                            </span>
                            <span
                                className={cn(
                                    'shrink-0 text-sm font-semibold tabular-nums',
                                    i.balance <= 0 && 'text-primary',
                                )}
                            >
                                {i.balance <= 0 ? 'Paid' : money(i.balance)}
                            </span>
                            <ChevronDown className="size-4 shrink-0 text-muted-foreground transition group-open:rotate-180" />
                        </summary>
                        <div className="grid gap-1 border-t border-border p-3 text-sm">
                            {i.items.map((item, n) => (
                                <p
                                    key={n}
                                    className="flex justify-between gap-3"
                                >
                                    <span>{item.description}</span>
                                    <span className="tabular-nums">
                                        {money(item.amount)}
                                    </span>
                                </p>
                            ))}
                            <p className="mt-1 flex justify-between gap-3 border-t border-border pt-1 font-medium">
                                <span>Total</span>
                                <span className="tabular-nums">
                                    {money(i.total)}
                                </span>
                            </p>
                            {i.paid > 0 && (
                                <p className="flex justify-between gap-3 text-muted-foreground">
                                    <span>Paid</span>
                                    <span className="tabular-nums">
                                        {money(i.paid)}
                                    </span>
                                </p>
                            )}
                            {i.parts.length > 0 && <PartList parts={i.parts} />}
                            <p className="text-xs text-muted-foreground">
                                Bill {i.number}
                            </p>
                        </div>
                    </details>
                </li>
            ))}
        </ul>
    );
}

/** A bill paid in parts: each part, by when, and what's paid on it. */
function PartList({ parts }: { parts: FeeInvoice['parts'] }) {
    return (
        <div className="mt-2 grid gap-1 rounded-lg bg-muted/50 p-2">
            <p className="text-xs font-medium text-muted-foreground">
                Paid in parts
            </p>
            {parts.map((part, n) => {
                const done = part.paid >= part.amount;

                return (
                    <p
                        key={n}
                        className={cn(
                            'flex justify-between gap-3',
                            part.late && 'font-medium text-destructive',
                        )}
                    >
                        <span>
                            {money(part.amount)} by {part.due_date}
                        </span>
                        <span className="tabular-nums">
                            {done
                                ? 'Paid'
                                : part.paid > 0
                                  ? `${money(part.amount - part.paid)} left`
                                  : part.late
                                    ? 'Late'
                                    : ''}
                        </span>
                    </p>
                );
            })}
        </div>
    );
}

/** Payments, newest first, with their receipts. */
export function PaymentList({
    payments,
    showChild,
    action,
}: {
    payments: FeePayment[];
    showChild: boolean;
    action?: (p: FeePayment) => ReactNode;
}) {
    if (payments.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">No payments yet.</p>
        );
    }

    return (
        <ul className="grid gap-2">
            {payments.map((p) => (
                <li
                    key={p.id}
                    className="flex flex-wrap items-center gap-3 rounded-xl border border-border p-3"
                >
                    <span className="min-w-0 flex-1">
                        <span className="block font-medium tabular-nums">
                            {money(p.amount)}
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                · {p.how}
                                {showChild && p.child ? ` · ${p.child}` : ''}
                            </span>
                        </span>
                        <span className="block text-xs text-muted-foreground">
                            {p.paid_on}
                            {p.reference ? ` · ref ${p.reference}` : ''}
                            {p.receipt_number
                                ? ` · receipt ${p.receipt_number}`
                                : ''}
                        </span>
                        {p.note && p.status !== 'successful' && (
                            <span className="mt-1 block text-xs">{p.note}</span>
                        )}
                    </span>
                    <span
                        className={cn(
                            'rounded-full px-2 py-0.5 text-xs font-medium',
                            paymentState[p.status].tone,
                        )}
                    >
                        {paymentState[p.status].label}
                    </span>
                    {p.receipt_url && p.status === 'successful' && (
                        <Link
                            href={p.receipt_url}
                            className="inline-flex items-center gap-1 text-sm font-medium text-primary"
                        >
                            <Receipt className="size-4" /> Receipt
                        </Link>
                    )}
                    {action?.(p)}
                </li>
            ))}
        </ul>
    );
}

/**
 * "What is it for?" on a payment, when the family has more than one bill
 * to pay: the chosen bill is paid first, anything over goes to the oldest.
 */
export function PaymentFor({ invoices }: { invoices: FeeInvoice[] }) {
    const open = invoices.filter((i) => i.balance > 0);

    if (open.length < 2) {
        return null;
    }

    return (
        <label className="grid gap-1.5 text-sm">
            <span className="font-medium">What is it for?</span>
            <select
                name="for_invoice_id"
                defaultValue=""
                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
            >
                <option value="">The oldest bills first</option>
                {[...open].reverse().map((i) => (
                    <option key={i.id} value={i.id}>
                        {i.term || 'Fees'}
                        {i.child ? ` · ${i.child}` : ''} ({money(i.balance)} to
                        pay)
                    </option>
                ))}
            </select>
        </label>
    );
}
