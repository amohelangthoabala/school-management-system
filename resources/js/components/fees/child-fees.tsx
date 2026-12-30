import { Landmark, Smartphone, Upload } from 'lucide-react';
import { useState } from 'react';
import Field from '@/components/field';
import FormDialog from '@/components/form-dialog';
import {
    InvoiceList,
    PaymentFor,
    PaymentList,
} from '@/components/fees/fee-account';
import type { FeeAccountData } from '@/components/fees/fee-account';
import PayMethod from '@/components/fees/pay-method';
import type { PayWay } from '@/components/fees/pay-method';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/money';
import { pay } from '@/routes/children';

export type ChildFeesData = FeeAccountData & {
    how: { mpesa: string | null; ecocash: string | null; bank: string | null };
};

const today = () => new Date().toISOString().slice(0, 10);

/**
 * A parent's view of the fees: what's owed, how to pay, and "I've paid"
 * with a photo of the slip or message.
 */
export default function ChildFees({
    fees,
    childId,
    childName,
}: {
    fees: ChildFeesData;
    childId: number;
    childName: string;
}) {
    const ways: PayWay[] = [
        ...(fees.how.mpesa ? (['mpesa'] as const) : []),
        ...(fees.how.ecocash ? (['ecocash'] as const) : []),
        ...(fees.how.bank ? (['bank'] as const) : []),
    ];
    const [way, setWay] = useState<PayWay>(ways[0] ?? 'mpesa');
    const family = fees.children.length > 1;
    const waiting = fees.payments.some((p) => p.status === 'pending');

    return (
        <section className="grid gap-5 rounded-3xl border border-border bg-card p-5 sm:p-8">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 className="font-display text-2xl font-semibold">
                        School fees
                    </h2>
                    <p className="mt-1 font-display text-3xl font-semibold tabular-nums">
                        {fees.owed > 0 ? money(fees.owed) : 'All paid'}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {fees.owed > 0
                            ? family
                                ? `still to pay, for ${fees.children
                                      .filter((c) => c.owed > 0)
                                      .map((c) => c.name.split(' ')[0])
                                      .join(' and ')}`
                                : 'still to pay'
                            : 'Thank you.'}
                        {fees.credit > 0
                            ? ` ${money(fees.credit)} paid in advance.`
                            : ''}
                    </p>
                    <NextPayment account={fees} />
                </div>
                {ways.length > 0 && (
                    <FormDialog
                        trigger={
                            <Button size="lg">
                                <Upload /> I’ve paid
                            </Button>
                        }
                        title="Tell the school you paid"
                        description="Add a photo of the bank slip or the M-Pesa or EcoCash message. The school checks it and sends your receipt."
                        form={pay.form(childId)}
                        submitLabel="Send to the school"
                    >
                        {(errors) => (
                            <>
                                <Field
                                    label="Amount you paid (M)"
                                    htmlFor="pay-amount"
                                    error={errors.amount}
                                >
                                    <Input
                                        id="pay-amount"
                                        name="amount"
                                        type="number"
                                        min={1}
                                        step="0.01"
                                        inputMode="decimal"
                                        defaultValue={
                                            fees.owed > 0
                                                ? fees.owed
                                                : undefined
                                        }
                                        required
                                    />
                                </Field>
                                <PaymentFor invoices={fees.invoices} />
                                <div className="grid gap-2">
                                    <p className="text-sm font-medium">
                                        How you paid
                                    </p>
                                    <PayMethod
                                        ways={ways}
                                        value={way}
                                        onChange={setWay}
                                    />
                                    <input
                                        type="hidden"
                                        name="gateway"
                                        value={way}
                                    />
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <Field
                                        label={
                                            way === 'bank'
                                                ? 'Reference'
                                                : 'Transaction ID'
                                        }
                                        htmlFor="pay-ref"
                                        optional
                                        error={errors.reference}
                                    >
                                        <Input id="pay-ref" name="reference" />
                                    </Field>
                                    <Field
                                        label="Paid on"
                                        htmlFor="pay-date"
                                        error={errors.paid_on}
                                    >
                                        <Input
                                            id="pay-date"
                                            name="paid_on"
                                            type="date"
                                            defaultValue={today()}
                                            max={today()}
                                            required
                                        />
                                    </Field>
                                </div>
                                <Field
                                    label="Photo of the slip or message"
                                    htmlFor="pay-proof"
                                    error={errors.proof}
                                >
                                    <Input
                                        id="pay-proof"
                                        name="proof"
                                        type="file"
                                        accept="image/*,application/pdf"
                                        required
                                    />
                                </Field>
                            </>
                        )}
                    </FormDialog>
                )}
            </div>

            {waiting && (
                <p className="rounded-xl bg-sun-soft/60 px-4 py-3 text-sm">
                    The school is checking a payment you sent. Your receipt
                    comes when they confirm it.
                </p>
            )}

            {fees.owed > 0 && ways.length > 0 && (
                <div className="grid gap-3 rounded-2xl bg-muted/60 p-4 text-sm">
                    <p className="font-medium">How to pay</p>
                    {fees.how.mpesa && (
                        <p className="flex items-start gap-2">
                            <Smartphone className="mt-0.5 size-4 shrink-0 text-primary" />
                            <span>M-Pesa: {fees.how.mpesa}</span>
                        </p>
                    )}
                    {fees.how.ecocash && (
                        <p className="flex items-start gap-2">
                            <Smartphone className="mt-0.5 size-4 shrink-0 text-primary" />
                            <span>EcoCash: {fees.how.ecocash}</span>
                        </p>
                    )}
                    {fees.how.bank && (
                        <p className="flex items-start gap-2">
                            <Landmark className="mt-0.5 size-4 shrink-0 text-primary" />
                            <span className="whitespace-pre-line">
                                {fees.how.bank}
                            </span>
                        </p>
                    )}
                    <p className="text-muted-foreground">
                        Use “{childName}” as the reference. Then press “I’ve
                        paid” and add a photo of the slip or message.
                    </p>
                </div>
            )}

            <div className="grid gap-5 lg:grid-cols-2">
                <div className="grid h-fit gap-3">
                    <h3 className="font-semibold">Bills</h3>
                    <InvoiceList invoices={fees.invoices} showChild={family} />
                </div>
                <div className="grid h-fit gap-3">
                    <h3 className="font-semibold">Payments and receipts</h3>
                    <PaymentList payments={fees.payments} showChild={family} />
                </div>
            </div>
        </section>
    );
}

/** What to pay next: what's late now, or the next part and its date. */
export function NextPayment({ account }: { account: FeeAccountData }) {
    if (account.owed <= 0) {
        return null;
    }

    if (account.due_now > 0) {
        return (
            <p className="mt-2 rounded-lg bg-destructive/10 px-3 py-1.5 text-sm font-medium text-destructive">
                {money(account.due_now)} should have been paid by now.
            </p>
        );
    }

    if (account.next && account.next.amount < account.owed) {
        return (
            <p className="mt-2 rounded-lg bg-sun-soft/60 px-3 py-1.5 text-sm">
                Next: <strong>{money(account.next.amount)}</strong>
                {account.next.due_date
                    ? ` by ${formatDay(account.next.due_date)}`
                    : ''}
            </p>
        );
    }

    return null;
}

const formatDay = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
    });
