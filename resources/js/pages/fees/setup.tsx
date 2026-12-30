import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { textareaClass } from '@/components/admission-field';
import Field from '@/components/field';
import InputError from '@/components/input-error';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index, setup } from '@/routes/fees';
import { save } from '@/routes/fees/setup';

type Fee = {
    id: number | null;
    name: string;
    is_optional: boolean;
    takers?: number | null;
    amounts: Record<number, number | string>;
};

type Props = {
    year: string | null;
    grades: { id: number; name: string }[];
    fees: Fee[];
    settings: {
        mpesa: string | null;
        ecocash: string | null;
        bank: string | null;
        due_days: number;
    };
};

/**
 * What each grade pays per term, the extras only some learners pay, and
 * how parents pay.
 */
export default function FeeSetup({ year, grades, fees, settings }: Props) {
    const blank = (name = '', optional = false): Fee => ({
        id: null,
        name,
        is_optional: optional,
        amounts: Object.fromEntries(grades.map((g) => [g.id, ''])),
    });

    const form = useForm({
        fees: fees.length > 0 ? fees : [blank('Tuition')],
        settings: {
            mpesa: settings.mpesa ?? '',
            ecocash: settings.ecocash ?? '',
            bank: settings.bank ?? '',
            due_days: settings.due_days,
        },
    });
    const errors = form.errors as Record<string, string | undefined>;

    const setFee = (i: number, change: Partial<Fee>) =>
        form.setData(
            'fees',
            form.data.fees.map((f, n) => (n === i ? { ...f, ...change } : f)),
        );

    const sameForAll = (i: number, value: string) =>
        setFee(i, {
            amounts: Object.fromEntries(grades.map((g) => [g.id, value])),
        });

    const total = (gradeId: number) =>
        form.data.fees
            .filter((f) => !f.is_optional)
            .reduce((sum, f) => sum + (Number(f.amounts[gradeId]) || 0), 0);

    return (
        <>
            <Head title="Fee amounts" />
            <PageBody>
                <PageHeader
                    title="Fee amounts"
                    description={`What each grade pays per term${year ? `, ${year}` : ''}. Leave an amount at 0 if a grade doesn’t pay it.`}
                />

                {grades.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-border bg-card p-6 text-sm text-muted-foreground">
                        Add this year’s grades and classes first; then set what
                        each grade pays.
                    </p>
                ) : (
                    <form
                        className="grid max-w-5xl gap-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.submit(save());
                        }}
                    >
                        <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                            {form.data.fees.map((fee, i) => (
                                <div
                                    key={i}
                                    className="grid gap-3 rounded-xl border border-border p-4"
                                >
                                    <div className="flex flex-wrap items-end gap-3">
                                        <Field
                                            label="Fee"
                                            htmlFor={`fee-${i}`}
                                            error={errors[`fees.${i}.name`]}
                                            className="min-w-48 flex-1"
                                        >
                                            <Input
                                                id={`fee-${i}`}
                                                value={fee.name}
                                                onChange={(e) =>
                                                    setFee(i, {
                                                        name: e.target.value,
                                                    })
                                                }
                                                placeholder="e.g. Tuition, Building fund, Transport"
                                                required
                                            />
                                        </Field>
                                        <Field
                                            label="Same for every grade"
                                            htmlFor={`all-${i}`}
                                            className="w-44"
                                        >
                                            <Input
                                                id={`all-${i}`}
                                                type="number"
                                                min={0}
                                                step="0.01"
                                                inputMode="decimal"
                                                placeholder="M"
                                                onChange={(e) =>
                                                    sameForAll(
                                                        i,
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Remove ${fee.name || 'this fee'}`}
                                            onClick={() => {
                                                if (
                                                    fee.id &&
                                                    !window.confirm(
                                                        `Stop charging “${fee.name}”? Bills already sent keep it.`,
                                                    )
                                                ) {
                                                    return;
                                                }

                                                form.setData(
                                                    'fees',
                                                    form.data.fees.filter(
                                                        (_, n) => n !== i,
                                                    ),
                                                );
                                            }}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                    <label className="flex items-start gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={fee.is_optional}
                                            onChange={(e) =>
                                                setFee(i, {
                                                    is_optional:
                                                        e.target.checked,
                                                })
                                            }
                                            className="mt-0.5 size-4 accent-[var(--primary)]"
                                        />
                                        <span>
                                            Only some learners pay this (like
                                            transport or lunch)
                                            {fee.is_optional && (
                                                <span className="block text-muted-foreground">
                                                    {fee.takers
                                                        ? `${fee.takers} ${fee.takers === 1 ? 'learner takes' : 'learners take'} it. `
                                                        : ''}
                                                    Tick it on each learner’s
                                                    fees page.
                                                </span>
                                            )}
                                        </span>
                                    </label>
                                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                        {grades.map((g) => (
                                            <label
                                                key={g.id}
                                                className="grid gap-1 text-xs text-muted-foreground"
                                            >
                                                {g.name}
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    step="0.01"
                                                    inputMode="decimal"
                                                    value={
                                                        fee.amounts[g.id] ?? ''
                                                    }
                                                    onChange={(e) =>
                                                        setFee(i, {
                                                            amounts: {
                                                                ...fee.amounts,
                                                                [g.id]: e.target
                                                                    .value,
                                                            },
                                                        })
                                                    }
                                                    placeholder="0"
                                                />
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                className="justify-self-start"
                                onClick={() =>
                                    form.setData('fees', [
                                        ...form.data.fees,
                                        blank(),
                                    ])
                                }
                            >
                                <Plus /> Add a fee
                            </Button>
                            <div className="grid gap-1 rounded-xl bg-muted/60 p-3 text-sm">
                                <p className="font-medium">
                                    Per term, before extras and discounts
                                </p>
                                <p className="text-muted-foreground">
                                    {grades
                                        .map(
                                            (g) =>
                                                `${g.name}: M${total(g.id).toLocaleString('en-GB')}`,
                                        )
                                        .join(' · ')}
                                </p>
                            </div>
                        </section>

                        <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                            <div>
                                <h2 className="font-display text-lg font-semibold">
                                    How parents pay
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Parents see this with their bill. After
                                    paying, they send a photo of the slip or
                                    message and you confirm it.
                                </p>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="M-Pesa number"
                                    htmlFor="mpesa"
                                    optional
                                    error={errors['settings.mpesa']}
                                >
                                    <Input
                                        id="mpesa"
                                        value={form.data.settings.mpesa}
                                        onChange={(e) =>
                                            form.setData('settings', {
                                                ...form.data.settings,
                                                mpesa: e.target.value,
                                            })
                                        }
                                        placeholder="e.g. 5812 3456 (Calvary School)"
                                    />
                                </Field>
                                <Field
                                    label="EcoCash number"
                                    htmlFor="ecocash"
                                    optional
                                    error={errors['settings.ecocash']}
                                >
                                    <Input
                                        id="ecocash"
                                        value={form.data.settings.ecocash}
                                        onChange={(e) =>
                                            form.setData('settings', {
                                                ...form.data.settings,
                                                ecocash: e.target.value,
                                            })
                                        }
                                        placeholder="e.g. 6212 3456"
                                    />
                                </Field>
                            </div>
                            <Field
                                label="Bank account"
                                htmlFor="bank"
                                optional
                                error={errors['settings.bank']}
                                hint="Bank, account name and number, branch. Ask parents to use the learner’s name as the reference."
                            >
                                <textarea
                                    id="bank"
                                    rows={3}
                                    className={textareaClass}
                                    value={form.data.settings.bank}
                                    onChange={(e) =>
                                        form.setData('settings', {
                                            ...form.data.settings,
                                            bank: e.target.value,
                                        })
                                    }
                                    placeholder={
                                        'Standard Lesotho Bank\nCalvary School, 0123456789\nMaseru branch'
                                    }
                                />
                            </Field>
                            <Field
                                label="Days to pay after a bill"
                                htmlFor="due_days"
                                error={errors['settings.due_days']}
                                className="w-48"
                            >
                                <Input
                                    id="due_days"
                                    type="number"
                                    min={0}
                                    max={120}
                                    value={form.data.settings.due_days}
                                    onChange={(e) =>
                                        form.setData('settings', {
                                            ...form.data.settings,
                                            due_days: Number(e.target.value),
                                        })
                                    }
                                />
                            </Field>
                        </section>

                        <InputError message={errors.fees} />
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <Button variant="ghost" asChild>
                                <Link href={index()}>Cancel</Link>
                            </Button>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                Save the fees
                            </Button>
                        </div>
                    </form>
                )}
            </PageBody>
        </>
    );
}

FeeSetup.layout = {
    breadcrumbs: [
        { title: 'Fees', href: index() },
        { title: 'Fee amounts', href: setup() },
    ],
};
