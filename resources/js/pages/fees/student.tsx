import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';
import Field from '@/components/field';
import FormDialog from '@/components/form-dialog';
import { NextPayment } from '@/components/fees/child-fees';
import {
    InvoiceList,
    PaymentFor,
    PaymentList,
} from '@/components/fees/fee-account';
import type { FeeAccountData } from '@/components/fees/fee-account';
import PayMethod from '@/components/fees/pay-method';
import type { PayWay } from '@/components/fees/pay-method';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import NativeSelect from '@/components/native-select';
import { money } from '@/lib/money';
import { index } from '@/routes/fees';
import { cancel } from '@/routes/fees/payments';
import { pay, save, show } from '@/routes/fees/students';

type Props = {
    student: {
        id: number;
        name: string;
        first_name: string;
        admission_number: string | null;
        classroom: string | null;
        extras: number[];
        discount_type: 'percent' | 'amount' | null;
        discount: number | null;
        discount_reason: string | null;
    };
    account: FeeAccountData;
    optionalFees: { id: number; name: string }[];
    contact: { name: string; phone: string | null } | null;
};

const today = () => new Date().toISOString().slice(0, 10);

/**
 * One learner's fees (with brothers' and sisters'): take a payment, see the
 * bills and receipts, set extras and a discount.
 */
export default function StudentFees({
    student: s,
    account,
    optionalFees,
    contact,
}: Props) {
    const receiptUrl = (usePage().flash as { receiptUrl?: string } | undefined)
        ?.receiptUrl;
    const [way, setWay] = useState<PayWay>('cash');
    const family = account.children.length > 1;

    return (
        <>
            <Head title={`${s.name}: fees`} />
            <PageBody>
                <div>
                    <Button variant="ghost" size="sm" asChild className="-ml-2">
                        <Link href={index()}>
                            <ArrowLeft /> Fees
                        </Link>
                    </Button>
                </div>
                <PageHeader
                    title={s.name}
                    description={[s.classroom, s.admission_number]
                        .filter(Boolean)
                        .join(' · ')}
                />

                {receiptUrl && (
                    <div className="flex flex-col gap-3 rounded-2xl border border-primary/40 bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm">
                            Recorded.{' '}
                            {contact
                                ? `${contact.name.split(' ')[0]} gets the receipt on WhatsApp.`
                                : 'Print the receipt for the parent.'}
                        </p>
                        <Button asChild size="sm" className="shrink-0">
                            <Link href={receiptUrl}>
                                <Printer /> Receipt
                            </Link>
                        </Button>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-[1fr_24rem]">
                    <div className="grid h-fit gap-6">
                        {/* What's owed */}
                        <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                            <p className="text-sm text-muted-foreground">
                                {family
                                    ? 'The family still owes'
                                    : 'Still to pay'}
                            </p>
                            <p className="font-display text-4xl font-semibold tabular-nums">
                                {account.owed > 0
                                    ? money(account.owed)
                                    : 'Paid up'}
                            </p>
                            <NextPayment account={account} />
                            {account.credit > 0 && (
                                <p className="text-sm text-primary">
                                    {money(account.credit)} paid in advance, for
                                    the next bill.
                                </p>
                            )}
                            {family && (
                                <ul className="grid gap-1 border-t border-border pt-3 text-sm">
                                    {account.children.map((c) => (
                                        <li
                                            key={c.id}
                                            className="flex justify-between gap-3"
                                        >
                                            {c.id === s.id ? (
                                                <span className="font-medium">
                                                    {c.name}
                                                </span>
                                            ) : (
                                                <Link
                                                    href={show(c.id)}
                                                    className="text-primary"
                                                >
                                                    {c.name}
                                                </Link>
                                            )}
                                            <span className="tabular-nums">
                                                {c.owed > 0
                                                    ? money(c.owed)
                                                    : 'Paid up'}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section className="grid gap-3">
                            <h2 className="font-display text-xl font-semibold">
                                Bills
                            </h2>
                            <InvoiceList
                                invoices={account.invoices}
                                showChild={family}
                            />
                        </section>

                        <section className="grid gap-3">
                            <h2 className="font-display text-xl font-semibold">
                                Payments
                            </h2>
                            <PaymentList
                                payments={account.payments}
                                showChild={family}
                                action={(p) =>
                                    p.status === 'successful' && (
                                        <Form
                                            {...cancel.form(p.id)}
                                            options={{ preserveScroll: true }}
                                            onBefore={() =>
                                                window.confirm(
                                                    `Cancel receipt ${p.receipt_number} (${money(p.amount)})? Use this only for a payment recorded by mistake.`,
                                                )
                                            }
                                        >
                                            <Button
                                                type="submit"
                                                variant="ghost"
                                                size="sm"
                                            >
                                                Cancel
                                            </Button>
                                        </Form>
                                    )
                                }
                            />
                        </section>
                    </div>

                    <div className="order-first grid h-fit gap-6 lg:order-none">
                        {/* Take a payment */}
                        <Form
                            {...pay.form(s.id)}
                            key={receiptUrl ?? 'new'}
                            options={{ preserveScroll: true }}
                            className="grid gap-4 rounded-2xl border-2 border-primary/30 bg-card p-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <h2 className="font-display text-lg font-semibold">
                                        Take a payment
                                    </h2>
                                    <Field
                                        label="Amount (M)"
                                        htmlFor="amount"
                                        error={errors.amount}
                                    >
                                        <Input
                                            id="amount"
                                            name="amount"
                                            type="number"
                                            min={1}
                                            step="0.01"
                                            inputMode="decimal"
                                            defaultValue={
                                                account.owed > 0
                                                    ? account.owed
                                                    : undefined
                                            }
                                            required
                                            className="text-lg"
                                        />
                                    </Field>
                                    <PaymentFor invoices={account.invoices} />
                                    <div className="grid gap-2">
                                        <p className="text-sm font-medium">
                                            How it was paid
                                        </p>
                                        <PayMethod
                                            ways={[
                                                'cash',
                                                'bank',
                                                'mpesa',
                                                'ecocash',
                                            ]}
                                            value={way}
                                            onChange={setWay}
                                        />
                                        <input
                                            type="hidden"
                                            name="method"
                                            value={
                                                way === 'cash'
                                                    ? 'cash'
                                                    : way === 'bank'
                                                      ? 'bank_transfer'
                                                      : 'mobile_money'
                                            }
                                        />
                                        {(way === 'mpesa' ||
                                            way === 'ecocash') && (
                                            <input
                                                type="hidden"
                                                name="gateway"
                                                value={way}
                                            />
                                        )}
                                        {errors.gateway && (
                                            <p className="text-sm text-destructive">
                                                {errors.gateway}
                                            </p>
                                        )}
                                    </div>
                                    {way !== 'cash' && (
                                        <Field
                                            label={
                                                way === 'bank'
                                                    ? 'Slip or reference number'
                                                    : 'Transaction ID'
                                            }
                                            htmlFor="reference"
                                            optional
                                            error={errors.reference}
                                        >
                                            <Input
                                                id="reference"
                                                name="reference"
                                            />
                                        </Field>
                                    )}
                                    <div className="grid grid-cols-2 gap-3">
                                        <Field
                                            label="Paid on"
                                            htmlFor="paid_on"
                                            error={errors.paid_on}
                                        >
                                            <Input
                                                id="paid_on"
                                                name="paid_on"
                                                type="date"
                                                defaultValue={today()}
                                                max={today()}
                                                required
                                            />
                                        </Field>
                                        <Field
                                            label="Paid by"
                                            htmlFor="payer_name"
                                            optional
                                            error={errors.payer_name}
                                        >
                                            <Input
                                                id="payer_name"
                                                name="payer_name"
                                                defaultValue={contact?.name}
                                            />
                                        </Field>
                                    </div>
                                    {family && (
                                        <p className="text-xs text-muted-foreground">
                                            It goes against the family’s oldest
                                            bills first.
                                        </p>
                                    )}
                                    <Button
                                        type="submit"
                                        size="lg"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Record and send the receipt
                                    </Button>
                                </>
                            )}
                        </Form>

                        {/* Extras and discount */}
                        <section className="grid gap-3 rounded-2xl border border-border bg-card p-5 text-sm">
                            <h2 className="font-display text-lg font-semibold">
                                {s.first_name}’s fees
                            </h2>
                            <p className="text-muted-foreground">
                                {s.extras.length > 0
                                    ? `Also pays: ${optionalFees
                                          .filter((f) =>
                                              s.extras.includes(f.id),
                                          )
                                          .map((f) => f.name)
                                          .join(', ')}.`
                                    : 'Pays the grade’s fees.'}{' '}
                                {s.discount
                                    ? `Discount: ${s.discount_type === 'percent' ? `${s.discount}%` : money(s.discount)}${s.discount_reason ? ` (${s.discount_reason})` : ''}.`
                                    : ''}
                            </p>
                            <FormDialog
                                trigger={
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="justify-self-start"
                                    >
                                        Change extras or discount
                                    </Button>
                                }
                                title={`${s.first_name}’s fees`}
                                description="If this term’s bill has no payments yet, it changes too."
                                form={save.form(s.id)}
                            >
                                {(errors) => (
                                    <>
                                        {optionalFees.length > 0 ? (
                                            <fieldset className="grid gap-2">
                                                <legend className="mb-1 text-sm font-medium">
                                                    Extras {s.first_name} takes
                                                </legend>
                                                {optionalFees.map((f) => (
                                                    <label
                                                        key={f.id}
                                                        className="flex items-center gap-2 text-sm"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            name="extras[]"
                                                            value={f.id}
                                                            defaultChecked={s.extras.includes(
                                                                f.id,
                                                            )}
                                                            className="size-4 accent-[var(--primary)]"
                                                        />
                                                        {f.name}
                                                    </label>
                                                ))}
                                            </fieldset>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                No extras yet. Add one (like
                                                transport) on the fee amounts
                                                page.
                                            </p>
                                        )}
                                        <div className="grid grid-cols-[1fr_8rem] gap-3">
                                            <Field
                                                label="Discount"
                                                htmlFor="discount"
                                                optional
                                                error={errors.discount}
                                            >
                                                <Input
                                                    id="discount"
                                                    name="discount"
                                                    type="number"
                                                    min={0}
                                                    step="0.01"
                                                    defaultValue={
                                                        s.discount ?? ''
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                label="As"
                                                htmlFor="discount_type"
                                            >
                                                <NativeSelect
                                                    id="discount_type"
                                                    name="discount_type"
                                                    defaultValue={
                                                        s.discount_type ??
                                                        'percent'
                                                    }
                                                    options={[
                                                        {
                                                            value: 'percent',
                                                            label: '%',
                                                        },
                                                        {
                                                            value: 'amount',
                                                            label: 'M',
                                                        },
                                                    ]}
                                                />
                                            </Field>
                                        </div>
                                        <Field
                                            label="Why"
                                            htmlFor="discount_reason"
                                            optional
                                            error={errors.discount_reason}
                                            hint="Shows on the bill, e.g. “Bursary” or “Staff child”."
                                        >
                                            <Input
                                                id="discount_reason"
                                                name="discount_reason"
                                                defaultValue={
                                                    s.discount_reason ?? ''
                                                }
                                            />
                                        </Field>
                                    </>
                                )}
                            </FormDialog>
                            {contact && (
                                <p className="border-t border-border pt-3 text-xs text-muted-foreground">
                                    Bills, receipts and reminders go to{' '}
                                    {contact.name}
                                    {contact.phone
                                        ? ` (${contact.phone})`
                                        : ''}{' '}
                                    on WhatsApp.
                                </p>
                            )}
                        </section>
                    </div>
                </div>
            </PageBody>
        </>
    );
}

StudentFees.layout = {
    breadcrumbs: [{ title: 'Fees', href: index() }],
};
