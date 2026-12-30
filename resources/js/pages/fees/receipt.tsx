import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { money } from '@/lib/money';

type Props = {
    school: {
        name: string;
        logo_url: string | null;
        phone: string | null;
        address: string | null;
    };
    payment: {
        receipt_number: string | null;
        amount: number;
        status: string;
        how: string;
        reference: string | null;
        paid_on: string | null;
        payer: string | null;
        student: string | null;
        admission_number: string | null;
        recorded_by: string | null;
        lines: { description: string; amount: number }[];
        credit: number;
    };
    owed: number;
    backUrl: string;
};

/** A receipt to print, or to keep on the phone. */
export default function ReceiptPage({
    school,
    payment: p,
    owed,
    backUrl,
}: Props) {
    const cancelled = p.status === 'refunded';

    return (
        <>
            <Head title={`Receipt ${p.receipt_number ?? ''}`} />
            <div className="min-h-svh bg-muted/40 px-4 py-6 print:bg-white print:p-0">
                <div className="mx-auto mb-4 flex max-w-xl items-center justify-between gap-2 print:hidden">
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={backUrl}>
                            <ArrowLeft /> Back
                        </Link>
                    </Button>
                    <Button size="sm" onClick={() => window.print()}>
                        <Printer /> Print
                    </Button>
                </div>

                <article className="relative mx-auto grid max-w-xl gap-6 rounded-2xl border border-border bg-card p-6 sm:p-8 print:border-0 print:shadow-none">
                    {cancelled && (
                        <p className="rounded-lg bg-destructive/10 px-3 py-2 text-center text-sm font-semibold text-destructive">
                            Cancelled: this receipt is no longer valid
                        </p>
                    )}
                    <header className="flex items-start justify-between gap-4">
                        <div className="flex items-center gap-3">
                            {school.logo_url && (
                                <img
                                    src={school.logo_url}
                                    alt=""
                                    className="size-14 rounded-xl object-contain"
                                />
                            )}
                            <div>
                                <p className="font-display text-xl font-semibold">
                                    {school.name}
                                </p>
                                {school.address && (
                                    <p className="text-xs whitespace-pre-line text-muted-foreground">
                                        {school.address}
                                    </p>
                                )}
                                {school.phone && (
                                    <p className="text-xs text-muted-foreground">
                                        {school.phone}
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="text-right">
                            <p className="text-xs tracking-wide text-muted-foreground uppercase">
                                Receipt
                            </p>
                            <p className="font-mono font-semibold">
                                {p.receipt_number}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {p.paid_on}
                            </p>
                        </div>
                    </header>

                    <dl className="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt className="text-muted-foreground">Learner</dt>
                            <dd className="font-medium">
                                {p.student}
                                {p.admission_number
                                    ? ` (${p.admission_number})`
                                    : ''}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Received from
                            </dt>
                            <dd className="font-medium">{p.payer ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Paid by</dt>
                            <dd className="font-medium">
                                {p.how}
                                {p.reference ? `, ref ${p.reference}` : ''}
                            </dd>
                        </div>
                        {p.recorded_by && (
                            <div>
                                <dt className="text-muted-foreground">
                                    Received by
                                </dt>
                                <dd className="font-medium">{p.recorded_by}</dd>
                            </div>
                        )}
                    </dl>

                    <div className="grid gap-1 border-y border-border py-3 text-sm">
                        {p.lines.map((l, i) => (
                            <p key={i} className="flex justify-between gap-3">
                                <span>{l.description}</span>
                                <span className="tabular-nums">
                                    {money(l.amount)}
                                </span>
                            </p>
                        ))}
                        {p.credit > 0 && (
                            <p className="flex justify-between gap-3">
                                <span>In advance, for the next bill</span>
                                <span className="tabular-nums">
                                    {money(p.credit)}
                                </span>
                            </p>
                        )}
                        <p className="mt-2 flex justify-between gap-3 font-display text-xl font-semibold">
                            <span>Amount received</span>
                            <span className="tabular-nums">
                                {money(p.amount)}
                            </span>
                        </p>
                    </div>

                    <p className="text-sm">
                        {owed > 0 ? (
                            <>
                                Still to pay:{' '}
                                <strong className="tabular-nums">
                                    {money(owed)}
                                </strong>
                            </>
                        ) : (
                            <strong>All fees are paid. Thank you.</strong>
                        )}
                    </p>
                    <p className="text-center text-xs text-muted-foreground">
                        Issued through Leseli
                    </p>
                </article>
            </div>
        </>
    );
}
